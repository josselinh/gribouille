<?php

namespace App\Enums;

/**
 * Languages the interface is available in. The user's choice (`users.locale`) also sets the language of the
 * emails they receive; visitors send the one of their device in the `X-Locale` header.
 *
 * The content (the words of the groups) has its own languages, one per version of the site: see `Locale`.
 */
enum InterfaceLocale: string
{
    case Fr = 'fr';

    case En = 'en';

    case Zh = 'zh';

    case De = 'de';
}
