<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\V1\StaffController;
use App\Http\Controllers\Api\V1\StoreController;
use App\Http\Controllers\Controller;
use App\Models\Pos\Staff;
use App\Models\Pos\StaffRole;
use App\Services\Pos\CheckoutOptions;
use App\Services\Pos\DataReset;
use App\Services\Pos\PasswordHasher;
use App\Services\Pos\Permissions;
use App\Services\Pos\PosSettings;
use App\Services\Pos\ReferenceData;
use App\Services\Pos\Finance\FinanceSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class SettingsController extends Controller
{
    public function index(Request $request, PosSettings $settings, ReferenceData $references, CheckoutOptions $checkout, DataReset $reset, FinanceSettings $finance): View
    {
        $isAdmin = $request->user()->isAdmin();
        $canStore = $request->user()->hasPermission('settings.manage');
        $canUsers = $request->user()->hasPermission('users.manage');

        return view('admin.settings', [
            'canStore' => $canStore, 'canUsers' => $canUsers,
            'settings' => $canStore ? $settings->all() : [],
            'checkout' => $canStore ? ['channels' => $checkout->channels(), 'tenders' => $checkout->tenders()] : [],
            'periodStartDay' => $finance->periodStartDay(),
            'currentPeriod' => $finance->periodFor(now()),
            'tenderDetails' => $canStore ? $finance->tenderDetails() : [],
            'references' => $canStore ? collect(ReferenceData::FIELDS)->map(fn ($max, $field) => $references->options($field))->all() : [],
            'roles' => $canUsers ? StaffRole::withCount('staff')->orderBy('id')->get() : collect(),
            'users' => $canUsers ? Staff::with('role')->orderBy('username')->get() : collect(),
            'permissions' => Permissions::ALL,
            'dataCounts' => $isAdmin ? $reset->counts() : null,   // "Delete all data" is shown to Admins only
            'lastReset' => $isAdmin ? $reset->lastReset() : null,
        ]);
    }

    public function store(Request $request, StoreController $store): RedirectResponse
    {
        $store->updateSettings($request);

        return back()->with('status', 'Store settings saved.');
    }

    /** Settings → Colour swatches: name → #rrggbb picked with the colour picker. */
    public function colors(Request $request): RedirectResponse
    {
        $v = $request->validate(['hex' => ['required', 'array', 'max:300'], 'hex.*' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/']]);
        \App\Services\Pos\ColorPalette::set($v['hex']);

        return redirect()->to(route('admin.settings').'#swatches')->with('status', 'Colour swatches saved. The shop and Inventory now use these shades.');
    }

    public function references(Request $request, ReferenceData $references): RedirectResponse
    {
        $v = $request->validate(['field' => ['required', 'in:category,brand,size,color'], 'values' => ['nullable', 'string', 'max:15000']]);
        $values = collect(preg_split('/\R/u', $v['values'] ?? ''))->map(fn ($s) => trim($s))->filter(fn ($s) => $s !== '')->unique(fn ($s) => mb_strtolower($s))->values()->all();
        if (count($values) > 200 || collect($values)->contains(fn ($s) => mb_strlen($s) > ReferenceData::FIELDS[$v['field']])) {
            throw ValidationException::withMessages(['values' => 'Use at most 200 values, within the field length limit.']);
        }
        $references->save($v['field'], $values);

        return back()->with('status', 'Reference list saved. Values already used by products remain available.');
    }

    /** Sales channels and payment tenders offered at checkout (one per line, in display order). */
    public function checkout(Request $request, CheckoutOptions $checkout): RedirectResponse
    {
        $v = $request->validate(['list' => ['required', 'in:channels,tenders'], 'values' => ['nullable', 'string', 'max:5000']]);
        $values = collect(preg_split('/\R/u', $v['values'] ?? ''))->map(fn ($s) => trim($s))->filter(fn ($s) => $s !== '')
            ->unique(fn ($s) => mb_strtolower($s))->values()->all();
        $limit = CheckoutOptions::LIMITS[$v['list']];
        $name = $v['list'] === 'channels' ? 'sales channel' : 'payment tender';
        if (! $values) {
            throw ValidationException::withMessages(['values' => "Add at least one {$name}."]);
        }
        if (count($values) > CheckoutOptions::MAX_VALUES || collect($values)->contains(fn ($s) => mb_strlen($s) > $limit)) {
            throw ValidationException::withMessages(['values' => 'Use at most '.CheckoutOptions::MAX_VALUES." values, {$limit} characters each."]);
        }
        $checkout->save($v['list'], $values);

        return back()->with('status', $v['list'] === 'channels' ? 'Sales channels saved.' : 'Payment tenders saved.');
    }

    /** Accounting period (cut-off): the day of the month each period starts. */
    public function finance(Request $request, FinanceSettings $finance): RedirectResponse
    {
        $v = $request->validate(['period_start_day' => ['required', 'integer', 'min:1', 'max:28']]);
        $finance->setPeriodStartDay((int) $v['period_start_day']);
        $p = $finance->periodFor(now());

        return back()->with('status', "Accounting periods now start on day {$v['period_start_day']}. Current period: {$p->label}.");
    }

    /** Payment tender details: QR code image, account name / number and instructions shown at the web POS. */
    public function tenders(Request $request, FinanceSettings $finance): RedirectResponse
    {
        $request->validate([
            'tender' => ['required', 'string', 'max:20'],
            'account_name' => ['nullable', 'string', 'max:100'],
            'account_number' => ['nullable', 'string', 'max:60'],
            'instructions' => ['nullable', 'string', 'max:300'],
            'qr' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:3072'],
            'remove_qr' => ['nullable', 'boolean'],
        ]);
        $all = $finance->tenderDetails();
        $name = $request->input('tender');
        abort_unless(array_key_exists($name, $all), 404);
        $d = $all[$name];
        $disk = Storage::disk(\App\Services\Pos\ProductImages::DISK);
        if (($request->boolean('remove_qr') || $request->hasFile('qr')) && $d['qr']) {
            $disk->delete(FinanceSettings::QR_DIR.'/'.$d['qr']);
            $d['qr'] = null;
        }
        if ($request->hasFile('qr')) {
            $file = $request->file('qr');
            $fileName = Str::slug($name).'-'.Str::lower(Str::random(8)).'.'.$file->extension();
            $file->storeAs(FinanceSettings::QR_DIR, $fileName, \App\Services\Pos\ProductImages::DISK);
            $d['qr'] = $fileName;
        }
        foreach (['account_name', 'account_number', 'instructions'] as $k) {
            $d[$k] = trim((string) $request->input($k, ''));
        }
        $all[$name] = $d;
        $finance->saveTenderDetails($all);

        return redirect()->to(route('admin.settings').'#tenders')->with('status', "{$name} details saved.");
    }

    /** Tender QR codes are public on purpose: customers scan them at the counter. */
    public function tenderQr(string $file)
    {
        $path = FinanceSettings::QR_DIR.'/'.$file;
        $disk = Storage::disk(\App\Services\Pos\ProductImages::DISK);
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, ['Cache-Control' => 'public, max-age=86400']);
    }

    public function role(Request $request, StaffController $staff, ?StaffRole $role = null): RedirectResponse
    {
        $request->merge(['permissions' => $request->input('permissions', [])]);
        try {
            $role ? $staff->updateRole($request, $role) : $staff->storeRole($request);
        } catch (ConflictHttpException $e) {
            throw ValidationException::withMessages(['role' => $e->getMessage()]);
        }

        return back()->with('status', 'User type saved.');
    }

    public function deleteRole(StaffRole $role, StaffController $staff): RedirectResponse
    {
        try {
            $staff->destroyRole($role);
        } catch (ConflictHttpException $e) {
            throw ValidationException::withMessages(['role' => $e->getMessage()]);
        }

        return back()->with('status', 'Unused user type deleted.');
    }

    public function user(Request $request, StaffController $controller, ?Staff $staff = null): RedirectResponse
    {
        try {
            $staff ? $controller->update($request, $staff) : $controller->store($request);
        } catch (ConflictHttpException $e) {
            throw ValidationException::withMessages(['staff' => $e->getMessage()]);
        }

        return back()->with('status', 'Staff account saved.');
    }

    /** The phrase an admin types to confirm deleting all data. */
    public const RESET_PHRASE = 'DELETE';

    /** JSON copy of everything "Delete all data" removes (Admin only). */
    public function dataBackup(Request $request, DataReset $reset): StreamedResponse
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only an Admin can download a full backup.');

        return response()->streamDownload(function () use ($reset) {
            echo json_encode($reset->backup(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }, 'boutique-backup-'.now()->format('Y-m-d-His').'.json', ['Content-Type' => 'application/json']);
    }

    /** Deletes items, stock history and sales; keeps staff accounts and user types (Admin, password, typed phrase). */
    public function dataReset(Request $request, DataReset $reset): RedirectResponse
    {
        $me = $request->user();
        abort_unless($me->isAdmin(), 403, 'Only an Admin can delete all data.');
        $v = $request->validate([
            'password' => ['required', 'string'],
            'confirm' => ['required', 'string'],
            'reset_settings' => ['nullable', 'boolean'],
        ]);
        $errors = [];
        if (! PasswordHasher::verify($v['password'], $me->password_hash)) {
            $errors['password'] = 'That password is not correct. Nothing was deleted.';
        }
        if (trim($v['confirm']) !== self::RESET_PHRASE) {
            $errors['confirm'] = 'Type '.self::RESET_PHRASE.' in capital letters to confirm. Nothing was deleted.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors)->errorBag('reset')->redirectTo(route('admin.settings').'#delete-data');
        }

        $n = $reset->run($me, (bool) ($v['reset_settings'] ?? false));

        return redirect()->to(route('admin.settings').'#delete-data')->with('status',
            "All data deleted: {$n['products']} items, {$n['sales']} sales and {$n['movements']} stock changes. Staff accounts were kept.");
    }
}
