const fs = require('node:fs');
const { test, expect } = require('@playwright/test');

const fixture = JSON.parse(fs.readFileSync(process.env.VISWIZ_E2E_FIXTURE || '/tmp/viswiz-e2e-fixture.json', 'utf8'));

test('opt-in downloads export safe CSV and chart images', async ({ page }) => {
  await page.goto(`/?page_id=${fixture.pageId}`);
  await expect.poll(() => page.evaluate(() => Boolean(window.VisWiz?.render))).toBe(true);

  await page.evaluate(() => {
    const rows = [
      { uuid: '1', label: 'Sales, "north"', value: 62 },
      { uuid: '2', label: '=HYPERLINK("http://example.invalid")', value: -5 },
    ];
    for (const [id, show] of [['downloads-on', true], ['downloads-off', false]]) {
      const box = document.createElement('div');
      box.className = 'viswiz-visualization';
      box.id = id;
      document.body.appendChild(box);
      window.VisWiz.render(box, { id: 7, title: 'Quarterly Sales', renderer: 'bar', settings: { title: 'Quarterly Sales', show_download: show }, data: { rows } });
    }
  });

  await expect(page.locator('#downloads-off .viswiz-downloads')).toHaveCount(0);
  const bar = page.locator('#downloads-on .viswiz-downloads');
  await expect(bar.getByRole('button')).toHaveText(['CSV', 'SVG', 'PNG']);

  const [csv] = await Promise.all([page.waitForEvent('download'), bar.getByRole('button', { name: 'Download data as CSV' }).click()]);
  expect(csv.suggestedFilename()).toBe('quarterly-sales.csv');
  const text = fs.readFileSync(await csv.path(), 'utf8').replace(/^\ufeff/, '');
  expect(text).toBe([
    'Label,Value',
    '"Sales, ""north""",62',
    `"'=HYPERLINK(""http://example.invalid"")",-5`,
    '',
  ].join('\r\n'));

  const [svg] = await Promise.all([page.waitForEvent('download'), bar.getByRole('button', { name: 'Download chart as SVG' }).click()]);
  expect(svg.suggestedFilename()).toBe('quarterly-sales.svg');
  const markup = fs.readFileSync(await svg.path(), 'utf8');
  expect(markup).toContain('xmlns="http://www.w3.org/2000/svg"');
  expect(markup).toContain('<rect');
  expect(markup).toMatch(/<rect[^>]*style="[^"]*fill:/); // Page CSS is inlined into the standalone file.

  const [png] = await Promise.all([page.waitForEvent('download'), bar.getByRole('button', { name: 'Download chart as PNG' }).click()]);
  expect(png.suggestedFilename()).toBe('quarterly-sales.png');
  const bytes = fs.readFileSync(await png.path());
  expect(bytes.subarray(1, 4).toString('latin1')).toBe('PNG');
});
