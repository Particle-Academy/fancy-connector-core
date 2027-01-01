/**
 * Reading a requested mode, as a TABLE — `fixtures/mode-requested/`, driven
 * here, by `php/tests/ModeRequestedTest.php` and by weaver's Python runtime.
 *
 * PHP read an unknown mode as auto, which is LIVE with credentials (Fancy,
 * 2027-01-01). This runtime refused one only by accident — it had no base URL
 * — and read an empty string as a mode rather than as auto. The table decides
 * both, once, for all three.
 */
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

import { callConnector, type ServiceDescriptor } from "../src/client";
import { ConnectorModeError, requestedMode } from "../src/mode";

type Case = { name: string; value: unknown; expect: "auto" | "fake" | "sandbox" | "live" | "refused" };
const table = JSON.parse(readFileSync(new URL("../fixtures/mode-requested/cases.json", import.meta.url), "utf8")) as {
  contract: { message: string };
  cases: Case[];
};

test("reads a usable table: every outcome present, names unique", () => {
  assert.ok(table.cases.length >= 20);
  assert.equal(new Set(table.cases.map((c) => c.name)).size, table.cases.length);
  assert.deepEqual([...new Set(table.cases.map((c) => c.expect))].sort(), ["auto", "fake", "live", "refused", "sandbox"]);
});

for (const c of table.cases) {
  test(`${c.name}: ${JSON.stringify(c.value)} is ${c.expect}`, () => {
    if (c.expect === "refused") {
      const message = table.contract.message.replace("{value}", JSON.stringify(c.value));
      assert.throws(() => requestedMode(c.value), (e: unknown) => e instanceof ConnectorModeError && e.message === message);
      return;
    }

    assert.equal(requestedMode(c.value) ?? "auto", c.expect);
  });
}

const service = {
  service: "example",
  title: "Example",
  sandbox: "none",
  baseUrls: { live: "https://api.example.test" },
  requires: ["token"],
  authorize: () => {},
  faker: () => ({}),
} as unknown as ServiceDescriptor;

for (const typo of ["Fake", "LIVE", "wrong", ""]) {
  const refused = typo !== "";
  test(`a call with mode ${JSON.stringify(typo)} and credentials ${refused ? "sends NOTHING" : "is auto: live"}`, async () => {
    let sent = 0;
    const call = callConnector(service, {
      operation: "thing_get",
      request: { method: "GET", path: "/things/1" },
      // What a host reading an environment variable passes: any string at all.
      mode: typo as never,
      credentials: { token: "t" },
      transport: async () => {
        sent += 1;
        return { status: 200, headers: {}, body: "{}" };
      },
    });

    if (refused) {
      await assert.rejects(call, ConnectorModeError);
      assert.equal(sent, 0);
    } else {
      assert.equal((await call).mode, "live");
      assert.equal(sent, 1);
    }
  });
}
