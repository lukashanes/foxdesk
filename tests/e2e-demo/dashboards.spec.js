const { test, expect } = require('@playwright/test');

test.setTimeout(150_000);

// Following every link can reach the demo limit of requests per minute; wait for the next window then.
async function withinLimit(request) {
  for (let attempt = 0; ; attempt += 1) {
    const status = (await request()).status();
    if (status !== 429 || attempt === 7) return status;
    await new Promise(resolve => setTimeout(resolve, 10_000));
  }
}
const open = async (page, url) => expect(await withinLimit(() => page.goto(url)), url).toBe(200);

const dashboards = {
  agent: ['.fdd-hero__value', '.fdd-chart__svg', '.fdd-feed__item', '.fdd-recent__row'],
  client: ['.fdd-hero__value', '.fdd-status li', '.fdd-chart__svg', '.client-overview .fdd-recent__row', '.workspace-ticket-row', '[data-work-event]'],
};
const readPages = {
  agent: ['work', 'tickets', 'ticket&t=demo0001', 'time', 'admin&section=reports', 'notifications', 'client&id=1'],
  client: ['work', 'tickets', 'ticket&t=demo0001', 'notifications'],
};
for (const role of ['agent', 'client']) {
  test(`${role} sees a filled dashboard and no control that the demo would refuse`, async ({ page }) => {
    await open(page, '/index.php?page=login');
    await page.getByRole('button', { name: `Open as ${role}` }).click();
    await expect(page).toHaveURL(/page=work(&|$)/);
    for (const selector of dashboards[role]) {
      expect(await page.locator(selector).filter({ visible: true }).count(), selector).toBeGreaterThan(0);
    }
    expect(await page.evaluate(() => document.fonts.check('400 16px Inter'))).toBe(true);
    const links = new Map();
    for (const name of readPages[role]) {
      await open(page, `/index.php?page=${name}`);
      const found = await page.evaluate(() => {
        const visible = item => item.checkVisibility({ visibilityProperty: true });
        return {
          writes: [...document.querySelectorAll('form[method=post] :is(button, input:not([type=hidden]), select, textarea), input[type=file]')]
            .filter(item => visible(item) && !item.closest('.demo-bar, [inert]')).map(item => item.outerHTML.slice(0, 120)),
          links: [...document.querySelectorAll('a[href*="index.php"]')]
            .filter(item => visible(item) && getComputedStyle(item).pointerEvents !== 'none').map(item => item.href),
        };
      });
      expect(found.writes, name).toEqual([]);
      for (const link of found.links.filter(item => !item.includes('#'))) {
        links.set(link.replace(/([?&](?:t|id|tags|user_id|organizations?(?:%5B%5D)?)=)[^&]*/g, '$1'), link);
      }
    }
    for (const link of links.values()) {
      expect(await withinLimit(() => page.request.get(link, { maxRedirects: 0 })), link).toBe(200);
    }
  });
}
