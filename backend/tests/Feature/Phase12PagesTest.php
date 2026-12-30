<?php

namespace Tests\Feature;

use Tests\TestCase;

class Phase12PagesTest extends TestCase
{
    public function test_friends_page_renders(): void
    {
        $this->get('/amis')->assertOk()->assertSee('/js/friends.js', false);
    }

    public function test_new_assets_exist(): void
    {
        foreach (['js/play.js', 'js/friends.js', 'js/rematch.js'] as $file) {
            $this->assertFileExists(public_path($file));
        }
    }
}
