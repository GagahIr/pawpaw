export default async function stopServer() {
  if (!process.env.PAWPAW_E2E_SHUTDOWN_TOKEN) throw new Error('Missing isolated server shutdown token.');
  const response = await fetch('http://127.0.0.1:8765/__pawpaw_test_shutdown', {
    method: 'POST', headers: { 'x-pawpaw-shutdown': process.env.PAWPAW_E2E_SHUTDOWN_TOKEN },
    signal: AbortSignal.timeout(5000),
  });
  if (!response.ok) throw new Error(`Test server shutdown returned ${response.status}`);
}
