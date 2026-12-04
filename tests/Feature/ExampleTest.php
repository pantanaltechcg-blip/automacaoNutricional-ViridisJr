<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_application_redirects_authenticated_user_from_root_to_recipes(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('recipes.index'));
    }
}
