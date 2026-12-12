<?php

declare(strict_types=1);

use Illuminate\Support\Arr;

it('ships the complete set of flow translations for each locale', function (string $locale): void {
    $lang = dirname(__DIR__, 2).'/resources/lang';
    $english = Arr::dot(require $lang.'/en/flow.php');
    $translations = Arr::dot(require $lang.'/'.$locale.'/flow.php');

    expect(array_keys($translations))->toEqualCanonicalizing(array_keys($english));
})->with(['de', 'es', 'fr', 'ja', 'ko', 'pt', 'zh_CN', 'zh_HK', 'zh_TW']);
