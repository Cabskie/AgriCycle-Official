import { createServer } from 'node:http';
import { randomUUID, timingSafeEqual } from 'node:crypto';

const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
const UPLOAD_PATH = '/api/camera-test';

function sendJson(response, status, body) {
  response.writeHead(status, {
    'Cache-Control': 'no-store',
    'Content-Type': 'application/json; charset=utf-8',
    'X-Content-Type-Options': 'nosniff',
  });
  response.end(JSON.stringify(body));
}

function tokenMatches(candidate, expected) {
  if (typeof candidate !== 'string' || typeof expected !== 'string' || expected.length < 32) {
    return false;
  }

  const candidateBytes = Buffer.from(candidate, 'utf8');
  const expectedBytes = Buffer.from(expected, 'utf8');
  return candidateBytes.length === expectedBytes.length
    && timingSafeEqual(candidateBytes, expectedBytes);
}

function isJpeg(data) {
  return data.length >= 5
    && data[0] === 0xff
    && data[1] === 0xd8
    && data[2] === 0xff
    && data[data.length - 2] === 0xff
    && data[data.length - 1] === 0xd9;
}

async function receiveTestImage(request, response) {
  const contentType = String(request.headers['content-type'] || '')
    .split(';', 1)[0]
    .trim()
    .toLowerCase();
  if (contentType !== 'image/jpeg') {
    request.resume();
    sendJson(response, 415, { error: 'Send a JPEG with Content-Type: image/jpeg.' });
    return;
  }

  const contentLength = request.headers['content-length'];
  if (typeof contentLength !== 'string' || !/^\d+$/.test(contentLength)) {
    request.resume();
    sendJson(response, 411, { error: 'Content-Length is required.' });
    return;
  }

  const declaredLength = Number(contentLength);
  if (!Number.isSafeInteger(declaredLength) || declaredLength < 1) {
    request.resume();
    sendJson(response, 400, { error: 'The JPEG body must not be empty.' });
    return;
  }
  if (declaredLength > MAX_IMAGE_BYTES) {
    request.resume();
    sendJson(response, 413, { error: 'JPEG must be 5 MB or smaller.' });
    return;
  }

  const chunks = [];
  let receivedBytes = 0;
  for await (const chunk of request) {
    receivedBytes += chunk.length;
    if (receivedBytes > MAX_IMAGE_BYTES || receivedBytes > declaredLength) {
      sendJson(response, 413, { error: 'JPEG exceeded the allowed request size.' });
      request.destroy();
      return;
    }
    chunks.push(chunk);
  }

  if (receivedBytes !== declaredLength) {
    sendJson(response, 400, { error: 'The received body did not match Content-Length.' });
    return;
  }

  const image = Buffer.concat(chunks, receivedBytes);
  if (!isJpeg(image)) {
    sendJson(response, 415, { error: 'The uploaded bytes are not a valid JPEG file.' });
    return;
  }

  sendJson(response, 202, {
    ok: true,
    test_id: randomUUID(),
    received_bytes: receivedBytes,
    stored: false,
    message: 'Connectivity test passed. The image was validated and discarded.',
  });
}

export function createApiServer({ deviceToken = process.env.AGRICYCLE_TEST_DEVICE_TOKEN } = {}) {
  return createServer((request, response) => {
    const requestUrl = new URL(request.url || '/', 'http://localhost');

    if (request.method === 'GET' && requestUrl.pathname === '/health') {
      sendJson(response, 200, { ok: true });
      return;
    }

    if (requestUrl.pathname !== UPLOAD_PATH) {
      sendJson(response, 404, { error: 'Route not found.' });
      return;
    }

    if (request.method !== 'POST') {
      response.setHeader('Allow', 'POST');
      request.resume();
      sendJson(response, 405, { error: 'POST is required.' });
      return;
    }

    if (typeof deviceToken !== 'string' || deviceToken.length < 32) {
      request.resume();
      sendJson(response, 503, { error: 'Upload test token is not configured.' });
      return;
    }

    if (!tokenMatches(request.headers['x-agricycle-device-token'], deviceToken)) {
      request.resume();
      sendJson(response, 401, { error: 'A valid test device token is required.' });
      return;
    }

    receiveTestImage(request, response).catch(() => {
      if (!response.headersSent) {
        sendJson(response, 400, { error: 'The upload request could not be read.' });
      }
    });
  });
}
