import assert from 'node:assert/strict';
import { after, before, describe, it } from 'node:test';
import { createApiServer } from './server.js';

const DEVICE_TOKEN = 'a'.repeat(64);
const TEST_JPEG = Buffer.from([0xff, 0xd8, 0xff, 0x00, 0x01, 0xff, 0xd9]);
let server;
let baseUrl;

before(async () => {
  server = createApiServer({ deviceToken: DEVICE_TOKEN });
  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  baseUrl = `http://127.0.0.1:${server.address().port}`;
});

after(async () => {
  await new Promise((resolve, reject) => {
    server.close((error) => error ? reject(error) : resolve());
  });
});

describe('Render camera connectivity test API', () => {
  it('reports readiness', async () => {
    const response = await fetch(`${baseUrl}/health`);
    assert.equal(response.status, 200);
    assert.deepEqual(await response.json(), { ok: true });
  });

  it('rejects uploads without the device token', async () => {
    const response = await fetch(`${baseUrl}/api/camera-test`, {
      method: 'POST',
      headers: { 'Content-Type': 'image/jpeg' },
      body: TEST_JPEG,
    });
    assert.equal(response.status, 401);
  });

  it('validates and discards an authenticated JPEG', async () => {
    const response = await fetch(`${baseUrl}/api/camera-test`, {
      method: 'POST',
      headers: {
        'Content-Type': 'image/jpeg',
        'X-AgriCycle-Device-Token': DEVICE_TOKEN,
      },
      body: TEST_JPEG,
    });
    const body = await response.json();

    assert.equal(response.status, 202);
    assert.equal(body.ok, true);
    assert.equal(body.received_bytes, TEST_JPEG.length);
    assert.equal(body.stored, false);
  });

  it('rejects invalid JPEG data', async () => {
    const response = await fetch(`${baseUrl}/api/camera-test`, {
      method: 'POST',
      headers: {
        'Content-Type': 'image/jpeg',
        'X-AgriCycle-Device-Token': DEVICE_TOKEN,
      },
      body: Buffer.from('not a jpeg'),
    });
    assert.equal(response.status, 415);
  });
});
