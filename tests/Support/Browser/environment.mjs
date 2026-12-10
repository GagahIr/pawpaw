import { fileURLToPath } from 'node:url';
import path from 'node:path';

export const projectRoot = fileURLToPath(new URL('../../..', import.meta.url));
const sqliteRuntime = path.join(projectRoot, 'test-results/runtime/browser');
const postgresRuntime = path.join(sqliteRuntime, 'pgsql');
export const runtime = process.env.PAWPAW_E2E_DATABASE === 'pgsql' ? postgresRuntime : sqliteRuntime;
export const e2eURL = 'http://127.0.0.1:8765';
const sqliteE2EEnv = {
  APP_ENV: 'testing', APP_DEBUG: 'true', APP_URL: e2eURL, APP_DOMAIN: '127.0.0.1',
  APP_KEY: `base64:${Buffer.alloc(32, 'a').toString('base64')}`,
  DB_CONNECTION: 'sqlite', DB_DATABASE: path.join(sqliteRuntime, 'database.sqlite'), DB_URL: '',
  CACHE_STORE: 'array', SESSION_DRIVER: 'file', SESSION_COOKIE: 'pawpaw_e2e_session',
  SESSION_DOMAIN: '', SESSION_SECURE_COOKIE: 'false', AUTH_GUARD: 'client',
  MAIL_MAILER: 'array', QUEUE_CONNECTION: 'sync', BROADCAST_CONNECTION: 'null',
  BCRYPT_ROUNDS: '4', LOG_CHANNEL: 'single',
  APP_CONFIG_CACHE: path.join(sqliteRuntime, 'config.php'),
  APP_ROUTES_CACHE: path.join(sqliteRuntime, 'routes.php'),
  APP_EVENTS_CACHE: path.join(sqliteRuntime, 'events.php'),
};

export const postgresE2EEnv = {
  ...sqliteE2EEnv,
  PAWPAW_E2E_DATABASE: 'pgsql',
  DB_CONNECTION: 'pgsql', DB_DATABASE: 'pawpaw_e2e_priority_test', DB_URL: '',
  DB_HOST: process.env.PAWPAW_TEST_PG_HOST ?? '127.0.0.1',
  DB_PORT: process.env.PAWPAW_TEST_PG_PORT ?? '5432',
  DB_USERNAME: process.env.PAWPAW_TEST_PG_USER ?? 'postgres',
  DB_PASSWORD: process.env.PAWPAW_TEST_PG_PASSWORD ?? 'postgres',
  SESSION_COOKIE: 'pawpaw_pg_e2e_session',
  APP_CONFIG_CACHE: path.join(postgresRuntime, 'config.php'),
  APP_ROUTES_CACHE: path.join(postgresRuntime, 'routes.php'),
  APP_EVENTS_CACHE: path.join(postgresRuntime, 'events.php'),
};

export const e2eEnv = {
  ...(process.env.PAWPAW_E2E_DATABASE === 'pgsql' ? postgresE2EEnv : sqliteE2EEnv),
  ...(process.env.PAWPAW_E2E_OWNER_LOGIN === '1' || process.env.PAWPAW_E2E_OWNER_MANAGEMENT === '1' || process.env.PAWPAW_E2E_OWNER_WORKFLOWS === '1' || process.env.PAWPAW_E2E_SUPER_ADMIN === '1' ? {
    ...(process.env.PAWPAW_E2E_OWNER_LOGIN === '1' ? { PAWPAW_E2E_OWNER_LOGIN: '1' } : {}),
    ...(process.env.PAWPAW_E2E_OWNER_MANAGEMENT === '1' ? { PAWPAW_E2E_OWNER_MANAGEMENT: '1' } : {}),
    ...(process.env.PAWPAW_E2E_OWNER_WORKFLOWS === '1' ? { PAWPAW_E2E_OWNER_WORKFLOWS: '1' } : {}),
    APP_DOMAIN: 'localhost', APP_URL: 'http://localhost:8765',
    CACHE_STORE: 'file',
  } : {}),
};
