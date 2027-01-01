<?php

declare(strict_types=1);

use ParticleAcademy\Connectors\ConnectorClient;
use ParticleAcademy\Connectors\ConnectorModeException;
use ParticleAcademy\Connectors\Mode;
use ParticleAcademy\Connectors\Tests\ScriptedTransport;
use ParticleAcademy\Connectors\TransportResponse;

use function ParticleAcademy\Connectors\Tests\exampleService;

/**
 * Reading a requested mode, as a TABLE — `fixtures/mode-requested/`, driven
 * here, by `tests/mode-requested.test.ts` and by weaver's Python runtime.
 *
 * The bug it exists for (Fancy, 2027-01-01): an unknown mode read as null,
 * null is auto, and auto is LIVE once credentials are passed — so
 * `SALESFORCE_MODE=Fake` called the real account, and without credentials the
 * same typo became fake, also silently. An unknown value is refused, by name,
 * before any request exists.
 */
$table = json_decode((string) file_get_contents(__DIR__.'/../../fixtures/mode-requested/cases.json'), true, 512, JSON_THROW_ON_ERROR);
$cases = $table['cases'];
$message = $table['contract']['message'];

it('reads a usable table: every outcome present, names unique', function () use ($cases) {
    expect(count($cases))->toBeGreaterThanOrEqual(20);
    expect(count(array_unique(array_column($cases, 'name'))))->toBe(count($cases));
    $outcomes = array_unique(array_column($cases, 'expect'));
    sort($outcomes);
    expect($outcomes)->toBe(['auto', 'fake', 'live', 'refused', 'sandbox']);
});

foreach ($cases as $case) {
    it("{$case['name']}: ".json_encode($case['value'], JSON_UNESCAPED_UNICODE)." is {$case['expect']}", function () use ($case, $message) {
        if ($case['expect'] === 'refused') {
            $shown = json_encode($case['value'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            expect(fn () => Mode::requested($case['value']))
                ->toThrow(ConnectorModeException::class, str_replace('{value}', $shown, $message));

            return;
        }

        $mode = Mode::requested($case['value']);
        expect($mode?->value ?? 'auto')->toBe($case['expect']);
    });
}

it('sends NOTHING for a mistyped mode, even with credentials and a transport ready', function (string $typo) {
    $transport = new ScriptedTransport(static fn (): TransportResponse => new TransportResponse(200, [], '{}'));

    expect(fn () => (new ConnectorClient)->call(
        service: exampleService(),
        operation: 'thing_create',
        config: ['mode' => $typo],
        request: ['method' => 'POST', 'path' => '/things'],
        credentials: ['token' => 't'],
        transport: $transport,
    ))->toThrow(ConnectorModeException::class, 'is not a connector mode');

    expect($transport->calls)->toBe(0);
})->with(['Fake', 'LIVE', 'wrong']);

it('still reads an empty or absent mode as auto: live with credentials', function (?string $empty) {
    $transport = new ScriptedTransport(static fn (): TransportResponse => new TransportResponse(200, [], '{}'));

    $result = (new ConnectorClient)->call(
        service: exampleService(),
        operation: 'thing_get',
        config: $empty === null ? [] : ['mode' => $empty],
        request: ['method' => 'GET', 'path' => '/things/1'],
        credentials: ['token' => 't'],
        transport: $transport,
    );

    expect($result->mode)->toBe(Mode::Live);
    expect($transport->calls)->toBe(1);
})->with([null, '', 'auto']);
