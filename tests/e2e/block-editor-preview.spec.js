const fs = require('node:fs');
const { test, expect } = require('@playwright/test');

const fixture = JSON.parse(fs.readFileSync(process.env.VISWIZ_E2E_FIXTURE || '/tmp/viswiz-e2e-fixture.json', 'utf8'));
const adminUser = process.env.VISWIZ_E2E_ADMIN_USER || 'admin';
const adminPassword = process.env.VISWIZ_E2E_ADMIN_PASSWORD || 'admin';

test('block editor previews the selected visualization with the public renderer', async ({ page }) => {
  const viswizErrors = [];
  page.on('pageerror', (error) => { if (/viswiz/i.test(error.stack || error.message)) viswizErrors.push(error.message); });

  await page.goto('/wp-login.php');
  await page.locator('#user_login').fill(adminUser);
  await page.locator('#user_pass').fill(adminPassword);
  await Promise.all([page.waitForURL(/\/wp-admin\//), page.locator('#wp-submit').click()]);

  await page.goto('/wp-admin/post-new.php?post_type=page');
  await expect.poll(() => page.evaluate(() => Boolean(window.wp?.data?.select('core/block-editor') && window.wp?.blocks?.getBlockType('viswiz/visualization'))), { timeout: 30_000 }).toBe(true);
  await page.evaluate(() => {
    window.wp.data.dispatch('core/preferences')?.set?.('core/edit-post', 'welcomeGuide', false);
    window.wp.data.dispatch('core/preferences')?.set?.('core', 'welcomeGuide', false);
  });

  // Empty block: the canvas shows a picker instead of a bare hint.
  await page.evaluate(() => {
    window.wp.data.dispatch('core/block-editor').insertBlocks(window.wp.blocks.createBlock('viswiz/visualization', {}));
  });
  const iframe = page.locator('iframe[name="editor-canvas"]');
  const canvas = (await iframe.count()) ? page.frameLocator('iframe[name="editor-canvas"]') : page;
  const block = canvas.locator('[data-type="viswiz/visualization"]').first();
  await expect(block.locator('select')).toBeVisible();

  // Selecting a visualization renders it in place with the site's renderer.
  await block.locator('select').selectOption(String(fixture.visualizationId));
  const preview = block.locator(`[data-viswiz-block-preview="${fixture.visualizationId}"]`);
  await expect(preview.locator('.viswiz-title, svg, canvas, .viswiz-graph-frame').first()).toBeVisible({ timeout: 20_000 });
  await expect(preview.locator('.viswiz-error')).toHaveCount(0);
  await expect(block.locator('.components-notice.is-error')).toHaveCount(0);
  expect(viswizErrors).toEqual([]);
});
