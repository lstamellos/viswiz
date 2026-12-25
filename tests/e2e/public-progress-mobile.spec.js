const fs = require('node:fs');
const { test, expect } = require('@playwright/test');

const fixture = JSON.parse(fs.readFileSync(process.env.VISWIZ_E2E_FIXTURE || '/tmp/viswiz-e2e-fixture.json', 'utf8'));

test('progress labels and values stay visually separate on narrow screens', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto(`/?page_id=${fixture.pageId}`);
  await expect.poll(() => page.evaluate(() => Boolean(window.VisWiz?.render))).toBe(true);

  const heads = await page.evaluate(() => {
    const box = document.createElement('div');
    box.className = 'viswiz-visualization';
    document.body.appendChild(box);
    const rows = [
      { uuid: '1', label: 'Short label', value: 100 },
      { uuid: '2', label: 'A considerably longer category label that has to wrap', value: 100 },
    ];
    window.VisWiz.render(box, { id: 7, title: 'Costs', renderer: 'progress', settings: { title: 'Costs', target: 400 }, data: { rows } });
    return [...box.querySelectorAll('.viswiz-progress-head')].map((head) => {
      const label = head.querySelector('strong').getBoundingClientRect();
      const value = head.querySelector('span').getBoundingClientRect();
      return { sideGap: value.left - label.right, stacked: value.top >= label.bottom, lines: head.querySelector('span').getClientRects().length };
    });
  });

  expect(heads).toHaveLength(2);
  heads.forEach((head) => {
    expect(head.stacked || head.sideGap >= 8).toBe(true);
    expect(head.lines).toBe(1);
  });
});
