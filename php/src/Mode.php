<?php

declare(strict_types=1);

namespace ParticleAcademy\Connectors;

/**
 * Which copy of a provider a connector talks to.
 *
 * | mode      | talks to                   | needs credentials | needs network |
 * |-----------|----------------------------|-------------------|---------------|
 * | `live`    | the provider, for real     | yes               | yes           |
 * | `sandbox` | the provider's test estate | yes (test ones)   | yes           |
 * | `fake`    | the connector's own faker  | no                | no            |
 *
 * ## The environment is the DEFAULT, never the constraint
 *
 * A locally-hosted project defaults to sandbox. It is not PINNED to sandbox: an
 * author who explicitly asks for `live` on their laptop gets `live`, because the
 * alternative — an environment that silently overrides a stated intention —
 * produces the worst outcome available here, which is a workflow that reports
 * success while having charged nobody. Equally, `sandbox` set explicitly stays
 * sandbox in production, which is how you stage a connector before cutting over.
 *
 * ## Why "fake" is a MODE and not a test double
 *
 * Every connector ships a faker, and it is reachable the same way in a test, in
 * a demo and on a laptop with no credentials. Making it a separate mechanism — a
 * mock injected only under test — would mean the code path a consumer develops
 * against is not the one that runs, and the fixtures would prove nothing about
 * the executor.
 */
enum Mode: string
{
    case Fake = 'fake';

    case Sandbox = 'sandbox';

    case Live = 'live';

    /** True when the mode reaches the provider over the network. */
    public function isRemote(): bool
    {
        return $this !== self::Fake;
    }

    /**
     * Parse a config value, or null when it is absent, empty or `auto`.
     *
     * `auto` maps to null on purpose: "let the rules decide" and "nobody said"
     * are the same instruction, and giving them separate representations would
     * mean two code paths that must never diverge. An empty string is the same
     * instruction too, because an unset environment variable arrives as one.
     *
     * ANYTHING ELSE IS REFUSED, before any request exists. Until 0.18.1 an
     * unknown value — `Fake`, `LIVE`, a typo — read as null, null is auto, and
     * auto is LIVE once credentials are passed: `SALESFORCE_MODE=Fake` wrote to
     * the real account (found by Fancy, 2027-01-01). The three runtimes are held
     * to `fixtures/mode-requested/cases.json`.
     *
     * @throws ConnectorModeException naming the value and the modes there are
     */
    public static function requested(mixed $value): ?self
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            if ($trimmed === '' || $trimmed === 'auto') {
                return null;
            }

            $mode = self::tryFrom($trimmed);
            if ($mode !== null) {
                return $mode;
            }
        }

        throw new ConnectorModeException(self::refusal($value));
    }

    /** The one wording, shared with TS and Python through the fixture. */
    public static function refusal(mixed $value): string
    {
        $shown = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return 'mode '.($shown === false ? get_debug_type($value) : $shown)
            .' is not a connector mode; use auto, fake, sandbox or live. Nothing was sent.';
    }
}
