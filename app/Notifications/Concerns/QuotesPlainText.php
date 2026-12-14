<?php

namespace App\Notifications\Concerns;

/**
 * Text a visitor typed, put into a Markdown email (Phase 9): Markdown's special characters are escaped, so a message
 * can't turn into links, images or formatting in our email (Blade escapes HTML already).
 */
trait QuotesPlainText
{
    protected function plain(string $text): string
    {
        return preg_replace('/([\\\\`*_{}\[\]()#+\-.!|>~<])/', '\\\\$1', trim($text)) ?? '';
    }
}
