<?php

namespace App\Console\Commands;

use App\Support\DarkTheme;
use Illuminate\Console\Command;

class BuildDarkTheme extends Command
{
    protected $signature = 'theme:dark';

    protected $description = 'Write the dark version of the stylesheets (run it after changing one of them)';

    public function handle(): int
    {
        foreach (DarkTheme::SHEETS as $sheet) {
            file_put_contents(public_path('assets/' . DarkTheme::darkPath($sheet)), DarkTheme::css(file_get_contents(public_path('assets/' . $sheet))));
            $this->line(DarkTheme::darkPath($sheet));
        }

        return self::SUCCESS;
    }
}
