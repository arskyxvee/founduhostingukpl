<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_application_redirects_home_to_items(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('items.index'));
    }
}
