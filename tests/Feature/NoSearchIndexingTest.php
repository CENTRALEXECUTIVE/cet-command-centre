<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NoSearchIndexingTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_tells_google_not_to_index_the_command_centre(): void
    {
        foreach (['/login', '/my-account', '/widget/book'] as $path) {
            $this->get($path)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }
}
