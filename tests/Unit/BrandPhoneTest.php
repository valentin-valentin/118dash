<?php

use App\Support\BrandPhone;

// Cas communs au serveur et au navigateur (tests/fixtures/phone-cases.json, aussi vérifiés côté navigateur) : A10
test('BrandPhone::normalize suit les cas communs', function () {
    $cases = json_decode(file_get_contents(__DIR__ . '/../fixtures/phone-cases.json'), true)['cases'];
    foreach ($cases as [$in, $out]) {
        expect(BrandPhone::normalize($in))->toBe($out, "normalize(« {$in} »)");
    }
});

test('BrandPhone::transferable : une seule règle pour Transfert', function () {
    expect(BrandPhone::transferable('+33123456789'))->toBeTrue()
        ->and(BrandPhone::transferable('+3226640200'))->toBeTrue()
        ->and(BrandPhone::transferable('+333646'))->toBeTrue()
        ->and(BrandPhone::transferable('0123456789'))->toBeFalse()
        ->and(BrandPhone::transferable('+33 1 23 45 67 89'))->toBeFalse()
        ->and(BrandPhone::transferable(''))->toBeFalse()
        ->and(BrandPhone::transferable(null))->toBeFalse();
});
