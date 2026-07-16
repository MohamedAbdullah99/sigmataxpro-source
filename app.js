const { createServer } = require('http');
const next = require('next');

const port = parseInt(process.env.PORT || '3000', 10);
const dev = process.env.NODE_ENV !== 'production';

let handle;
let ready = false;

try {
  const app = next({ dev, webpack: true });
  handle = app.getRequestHandler();
  app.prepare()
    .then(() => { ready = true; })
    .catch(() => { /* build not ready yet */ });
} catch (e) {
  /* next not installed or build missing */
}

const server = createServer((req, res) => {
  if (!ready || !handle) {
    res.writeHead(503, { 'Content-Type': 'text/plain' });
    res.end('Next.js is building. Please wait and reload.');
    return;
  }
  handle(req, res);
});

server.listen(port, () => {
  console.log(`> Server listening on port ${port}`);
});
