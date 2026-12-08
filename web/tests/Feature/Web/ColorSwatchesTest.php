<?php

namespace Tests\Feature\Web;

use App\Services\Pos\ColorPalette;
use App\Support\Look;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ColorSwatchesTest extends TestCase
{
    use RefreshDatabase;

    public function test_picked_shades_drive_every_swatch_and_items_can_have_several_colours(): void
    {
        ColorPalette::flush();
        $this->assertSame(['Black', 'Red', 'White'], ColorPalette::split('Black + Red, White'));

        ColorPalette::set(['Black' => '#0B0B0C', 'Red' => '#c1121f', 'Broken' => 'not-a-colour']);
        ColorPalette::flush();
        $this->assertSame('#0b0b0c', Look::hex('black'));
        $this->assertSame('#0b0b0c', Look::hex('Black, Red'));   // first colour is the main one
        $this->assertSame('linear-gradient(135deg, #0b0b0c 0% 50%, #c1121f 50% 100%)', Look::swatch('Black, Red'));
        $this->assertNull(ColorPalette::hexFor('Broken'));
        $this->assertSame('dark', Look::tones('Black'));
    }
}
