import { test, expect } from '@playwright/test';

test.use({
  baseURL: 'http://localhost:8000',
  channel: 'msedge',
  viewport: { width: 390, height: 844 },
});

test('mobile navigation closes after selecting a landing section', async ({ page }) => {
  await page.goto('/');
  const sidebar = page.locator('[data-flux-sidebar]');
  await page.getByRole('button', { name: 'Buka navigasi', exact: true }).click();
  await expect(sidebar).toBeInViewport();

  await sidebar.getByRole('link', { name: 'Layanan', exact: true }).click();

  await expect(page).toHaveURL(/\/#services$/);
  await expect(sidebar).not.toBeInViewport();
  await expect(page.getByRole('heading', { name: 'Lagi butuh perawatan apa untuk si kesayangan?' })).toBeInViewport();
});
