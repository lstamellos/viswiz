const fs = require('node:fs');
const { test, expect } = require('@playwright/test');

const fixture = JSON.parse(fs.readFileSync(process.env.VISWIZ_E2E_FIXTURE || '/tmp/viswiz-e2e-fixture.json', 'utf8'));

test('extensions can register renderers and observe renders', async ({ page }) => {
  await page.goto(`/?page_id=${fixture.pageId}`);
  await expect.poll(() => page.evaluate(() => Boolean(window.VisWiz?.registerRenderer))).toBe(true);

  const result = await page.evaluate(() => {
    const events = [];
    document.addEventListener('viswiz:rendered', (event) => events.push(event.detail.spec.renderer));
    window.VisWiz.registerRenderer('heatmap', (container, spec) => {
      const cell = document.createElement('p');
      cell.className = 'custom-heatmap';
      cell.textContent = `${spec.data.rows.length} cells`;
      container.appendChild(cell);
    });
    window.VisWiz.registerRenderer('pie', (container) => container.appendChild(document.createElement('blink')));
    let rejected = false;
    try { window.VisWiz.registerRenderer('Bad Key', () => {}); } catch (_) { rejected = true; }

    const custom = document.createElement('div');
    const pie = document.createElement('div');
    document.body.append(custom, pie);
    window.VisWiz.render(custom, { id: 1, renderer: 'heatmap', settings: {}, data: { rows: [{ label: 'a', value: 1 }, { label: 'b', value: 2 }] } });
    window.VisWiz.render(pie, { id: 2, renderer: 'pie', settings: {}, data: { rows: [{ label: 'a', value: 1 }] } });
    return {
      custom: custom.querySelector('.custom-heatmap')?.textContent,
      pieReplaced: Boolean(pie.querySelector('blink')),
      pieSvg: Boolean(pie.querySelector('svg')),
      rejected,
      events,
    };
  });

  expect(result.custom).toBe('2 cells');
  expect(result.pieReplaced).toBe(false);
  expect(result.pieSvg).toBe(true);
  expect(result.rejected).toBe(true);
  expect(result.events).toEqual(['heatmap', 'pie']);
});
