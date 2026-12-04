import { createApiServer } from './server.js';

const port = Number(process.env.PORT) || 10000;
const server = createApiServer();

server.listen(port, '0.0.0.0', () => {
  console.log(`AgriCycle Render camera test API listening on port ${port}.`);
});
