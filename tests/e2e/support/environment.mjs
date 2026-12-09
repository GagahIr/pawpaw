import { fileURLToPath } from 'node:url';
import path from 'node:path';

export const projectRoot = fileURLToPath(new URL('../../..', import.meta.url));
export const runtime = path.join(projectRoot, 'tests/e2e/.runtime');
export const e2eURL = 'http://127.0.0.1:8765';
export const e2eEnv = {
  APP_ENV: 'testing', APP_DEBUG: 'true', APP_URL: e2eURL, APP_DOMAIN: '127.0.0.1',
  APP_KEY: `base64:${Buffer.alloc(32, 'a').toString('base64')}`,
  DB_CONNECTION: 'sqlite', DB_DATABASE: path.join(runtime, 'database.sqlite'), DB_URL: '',
  CACHE_STORE: 'array', SESSION_DRIVER: 'file', SESSION_COOKIE: 'pawpaw_e2e_session',
  SESSION_DOMAIN: '', SESSION_SECURE_COOKIE: 'false', AUTH_GUARD: 'client',
  MAIL_MAILER: 'array', QUEUE_CONNECTION: 'sync', BROADCAST_CONNECTION: 'null',
  BCRYPT_ROUNDS: '4', LOG_CHANNEL: 'single',
  APP_CONFIG_CACHE: path.join(runtime, 'config.php'),
  APP_ROUTES_CACHE: path.join(runtime, 'routes.php'),
  APP_EVENTS_CACHE: path.join(runtime, 'events.php'),
};
