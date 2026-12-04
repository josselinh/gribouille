<?php

namespace App\Enums;

/**
 * Languages of the content: the language of the words of a group or of the groups of a collection (`language`),
 * which is also that of a version of the site (`/fr`, `/de`, see `IndexedLocales`). The interface is available in more languages:
 * see `InterfaceLocale`.
 */
enum Locale: string
{
    case Fr = 'fr';

    case En = 'en';

    case De = 'de';

    /**
     * Name of the language in the current interface language, e.g. "English".
     */
    public function label(): string
    {
        return __("languages.{$this->value}");
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
