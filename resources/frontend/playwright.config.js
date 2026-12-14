import { fileURLToPath } from 'url';
import { resolve } from 'path';
import { defineConfig } from '@playwright/test';

const pluginRoot = fileURLToPath(new URL('../..', import.meta.url));
const e2eDb = resolve(pluginRoot, 'tmp', 'e2e.sqlite').replace(/\\/g, '/');

/**
 * End-to-end suite for the AiObservability dashboard.
 *
 * No Pest: the PHP suite stays PHPUnit-only. The `webServer` entry seeds a
 * file sqlite database (`tmp/e2e.sqlite`, deterministic on every run) and
 * serves the TestApp through `tests/e2e-router.php`, which mirrors the Nexus
 * `CakeHttpServer` split: static files from the committed `webroot/frontend`
 * build, everything else through the Cake stack.
 *
 * Against a separately booted server: `E2E_BASE_URL=http://127.0.0.1:8765 npm run test:e2e`.
 * One-time setup: `npm run build` + `npx playwright install chromium`.
 */
export default defineConfig({
    testDir: './e2e',
    fullyParallel: true,
    retries: process.env.CI ? 2 : 0,
    use: {
        baseURL: process.env.E2E_BASE_URL ?? 'http://127.0.0.1:8765',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    webServer: process.env.E2E_BASE_URL
        ? undefined
        : {
              command: 'php ../../tests/seed-e2e.php && php -S 127.0.0.1:8765 -t ../../webroot ../../tests/e2e-router.php',
              url: 'http://127.0.0.1:8765/ai-observability/overview',
              reuseExistingServer: !process.env.CI,
              timeout: 120_000,
              env: {
                  db_dsn: `sqlite:///${e2eDb}`,
              },
          },
});
