<?php

namespace Tests\Feature\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Tests\TestCase;

class MailLayoutTest extends TestCase
{
    public function test_the_header_of_emails_shows_the_second_part_of_the_name_as_an_exponent(): void
    {
        config(['app.name' => 'Skribbl-Tools']);

        $html = (string) (new MailMessage)->line('Hello')->render();

        $this->assertMatchesRegularExpression('/>\s*Skribbl<sup[^>]*>Tools<\/sup>/', $html);
        $this->assertStringContainsString('© '.date('Y').' Skribbl-Tools.', $html);
    }
}
