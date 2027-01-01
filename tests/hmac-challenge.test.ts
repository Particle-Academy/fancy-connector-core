/**
 * Answering an HMAC challenge (Zoom's endpoint.url_validation), as a TABLE —
 * `fixtures/hmac-challenge/`, driven here, by `php/tests/HmacChallengeTest.php`
 * and by weaver's Python runtime. A challenge is answered ONLY after the
 * delivery verified: the answer is an HMAC under the secret that signs every
 * delivery, of a string the caller chose.
 */
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { test } from "node:test";

import { hmacChallengeResponse } from "../src/index";

const table = JSON.parse(readFileSync(new URL("../fixtures/hmac-challenge/cases.json", import.meta.url), "utf8"));
const cases = table.cases as Array<{ id: string; title: string; input: any; expected: unknown }>;

test("reads a usable table: 11 cases, unique ids, an answer, a 401, a 400 and a null", () => {
  assert.equal(cases.length, 11);
  assert.equal(new Set(cases.map((c) => c.id)).size, cases.length);
  const statuses = cases.map((c) => (c.expected as { status?: number } | null)?.status ?? null);
  for (const s of [200, 401, 400, null]) assert.ok(statuses.includes(s), `no case answers ${s}`);
});

for (const c of cases) {
  test(`${c.id}: ${c.title}`, async () => {
    const { challenge, raw, secret, verification } = c.input;

    assert.deepEqual((await hmacChallengeResponse(challenge, raw, secret, verification)) ?? null, c.expected);
  });
}

test("answers nothing when no secret is configured, even for a verified challenge", async () => {
  const { challenge, raw, verification } = cases[0]!.input;

  assert.deepEqual(await hmacChallengeResponse(challenge, raw, undefined, verification), {
    status: 401,
    contentType: "text/plain",
    body: "challenge refused: no secret configured",
  });
});
