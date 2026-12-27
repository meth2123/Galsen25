<?php

namespace Tests\Feature;

use Tests\TestCase;

class Phase13PagesTest extends TestCase
{
    public function test_game_page_has_presence_and_chat_areas(): void
    {
        $this->get('/jeu/1')
            ->assertOk()
            ->assertSee('id="presenceBox"', false)
            ->assertSee('id="chatCard"', false)
            ->assertSee('/js/live.js', false);
    }

    public function test_layout_exposes_the_realtime_config_and_client(): void
    {
        $this->get('/')->assertOk()->assertSee('GALSEN_WS', false)->assertSee('/js/realtime.js', false);
    }

    public function test_new_assets_exist(): void
    {
        foreach (['js/realtime.js', 'js/live.js'] as $file) {
            $this->assertFileExists(public_path($file));
        }
    }
}
