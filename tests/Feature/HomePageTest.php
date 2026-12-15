<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    #[Test]
    public function the_app_shell_loads(): void
    {
        $this->withoutVite()->get('/')->assertOk()->assertSee('<div id="app">', escape: false);
    }
}
