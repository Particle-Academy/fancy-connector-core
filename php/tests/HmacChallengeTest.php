<?php

declare(strict_types=1);

use ParticleAcademy\Connectors\WebhookVerifier;

/**
 * Answering an HMAC challenge (Zoom's endpoint.url_validation), as a TABLE —
 * `fixtures/hmac-challenge/`, driven here, by `tests/hmac-challenge.test.ts`
 * and by weaver's Python runtime. The rule the table exists for: a challenge
 * is answered ONLY after the delivery verified, because the answer is an HMAC
 * under the secret that signs every delivery, of a string the caller chose.
 */
$table = json_decode((string) file_get_contents(__DIR__.'/../../fixtures/hmac-challenge/cases.json'), true, 512, JSON_THROW_ON_ERROR);
$cases = $table['cases'];

it('reads a usable table: 11 cases, unique ids, an answer, a 401, a 400 and a null', function () use ($cases) {
    expect($cases)->toHaveCount(11);
    expect(count(array_unique(array_column($cases, 'id'))))->toBe(count($cases));
    $statuses = array_map(fn ($c) => $c['expected']['status'] ?? null, $cases);
    expect($statuses)->toContain(200)->toContain(401)->toContain(400)->toContain(null);
});

foreach ($cases as $case) {
    it("{$case['id']}: {$case['title']}", function () use ($case) {
        $in = $case['input'];

        $answer = WebhookVerifier::hmacChallengeResponse($in['challenge'], $in['raw'], $in['secret'], $in['verification']);

        expect($answer)->toBe($case['expected']);
    });
}

it('answers nothing when no secret is configured, even for a verified challenge', function () use ($cases) {
    $in = $cases[0]['input'];

    expect(WebhookVerifier::hmacChallengeResponse($in['challenge'], $in['raw'], null, $in['verification']))
        ->toBe(['status' => 401, 'contentType' => 'text/plain', 'body' => 'challenge refused: no secret configured']);
});
