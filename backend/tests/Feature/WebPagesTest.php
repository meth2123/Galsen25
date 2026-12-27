<?php

namespace Tests\Feature;

use Tests\TestCase;

class WebPagesTest extends TestCase
{
    public function test_every_page_renders(): void
    {
        foreach (['/', '/jouer', '/classements', '/regles', '/connexion', '/profil', '/jeu/1'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_game_page_carries_its_id_and_scripts(): void
    {
        $this->get('/jeu/42')
            ->assertOk()
            ->assertSee('data-id="42"', false)
            ->assertSee('/js/game.js', false);
    }

    public function test_assets_exist(): void
    {
        foreach (['css/galsen.css', 'js/galsen.js', 'js/pages.js', 'js/game.js'] as $file) {
            $this->assertFileExists(public_path($file));
        }
    }

    public function test_initial_board_is_public_and_comes_from_the_engine(): void
    {
        $r = $this->getJson('/api/initial-board')->assertOk();

        $pieces = collect($r->json('board'))->flatten(1)->filter();
        $this->assertCount(5, $r->json('board'));
        $this->assertSame(12, $pieces->where('color', 'black')->count());
        $this->assertSame(12, $pieces->where('color', 'white')->count());
    }
}
