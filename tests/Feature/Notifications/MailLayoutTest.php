<?php

namespace Tests\Feature\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Tests\TestCase;

class MailLayoutTest extends TestCase
{
    public function test_the_header_of_emails_shows_the_name_of_the_application(): void
    {
        config(['app.name' => 'Gribouille']);

        $html = (string) (new MailMessage)->line('Hello')->render();

        $this->assertMatchesRegularExpression('/>\s*Gribouille\s*<\/a>/', $html);
        $this->assertStringNotContainsString('<sup', $html);
        $this->assertStringContainsString('© '.date('Y').' Gribouille.', $html);
    }
}
