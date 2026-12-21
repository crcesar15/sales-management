declare const process: { env: { PW_TEST_PORT?: string } };

const port = process.env.PW_TEST_PORT ?? '31847';
if (!/^[1-9]\d{0,4}$/.test(port) || Number(port) > 65535) {
  throw new Error('PW_TEST_PORT must be an integer between 1 and 65535.');
}

export const browserPort = Number(port);
export const browserHost = `127.0.0.1:${browserPort}`;
export const browserOrigin = new URL(`http://${browserHost}`).origin;
