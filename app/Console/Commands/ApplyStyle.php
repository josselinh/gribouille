<?php

namespace App\Console\Commands;

use App\Enums\Style;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:apply-style {style? : The style to give every user (leave empty to only list the styles)} {--force : Apply without asking for confirmation}')]
#[Description('List the interface styles with how many users have each one, and optionally give one style to every user')]
class ApplyStyle extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->listStyles();

        if ($this->argument('style') === null) {
            $this->line(__('styles.command.how_to_apply'));

            return self::SUCCESS;
        }

        $style = Style::tryFrom($this->argument('style'));

        if ($style === null) {
            $this->error(__('styles.command.unknown_style', [
                'style' => $this->argument('style'),
                'styles' => implode(', ', array_column(Style::cases(), 'value')),
            ]));

            return self::FAILURE;
        }

        $usersToChange = User::query()->where('style', '!=', $style->value)->count();

        if ($usersToChange === 0) {
            $this->info(__('styles.command.unchanged', ['style' => $style->value]));

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm(trans_choice('styles.command.confirm', $usersToChange, ['style' => $style->value, 'count' => $usersToChange]))) {
            $this->line(__('styles.command.cancelled'));

            return self::SUCCESS;
        }

        $changedUsers = User::query()->where('style', '!=', $style->value)->update(['style' => $style->value]);

        $this->info(trans_choice('styles.command.applied', $changedUsers, ['style' => $style->value, 'count' => $changedUsers]));

        return self::SUCCESS;
    }

    /**
     * Show every style with the number of users who have it.
     */
    private function listStyles(): void
    {
        $userCountsByStyle = User::query()
            ->toBase()
            ->selectRaw('style, count(*) as aggregate')
            ->groupBy('style')
            ->pluck('aggregate', 'style');

        $this->table(
            [__('styles.command.style_column'), __('styles.command.users_column')],
            array_map(
                fn (Style $style): array => [$style->value, (int) ($userCountsByStyle[$style->value] ?? 0)],
                Style::cases(),
            ),
        );
    }
}
