const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { test, expect } = require('@playwright/test');
const { ticketSubjects } = require('../../bin/demo-fixtures.json');

const root = path.resolve(__dirname, '../..');
const loginUrl = '/index.php?page=login';
const ownTicket = '/index.php?page=ticket&t=demo0001';
const anotherTicket = '/index.php?page=ticket&t=demo0002';
const internalNote = 'Checked the identity provider logs and isolated the repeated challenge failure.';
const publicReply = 'The replacement profile now connects correctly.';
const today = Date.now();
const day = 86_400_000;
const from = new Date(today - 45 * day).toISOString().slice(0, 10);
const to = new Date(today + day).toISOString().slice(0, 10);
const range = `period=custom&from_date=${from}&to_date=${to}`;

async function openPage(page, url) {
  const response = await page.goto(url);
  expect(response.status(), url).toBe(200);
  expect(response.headers()['x-robots-tag']).toContain('noindex');
}

function trackBrowserErrors(page) {
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  page.on('console', message => {
    if (message.type() === 'error') errors.push(message.text());
  });
  return errors;
}

async function signIn(page, role) {
  await openPage(page, loginUrl);
  await expect(page.locator('input[name=password]')).toHaveCount(0);
  await expect(page.getByText('Demo data · Read-only · Reset every night')).toBeVisible();
  await page.getByRole('button', { name: `Open as ${role}` }).click();
  await expect(page).toHaveURL(/page=work(&|$)/);
}

// Every row must have a cell for each column header, with a status, for every role.
async function expectFullTicketRows(page) {
  const table = page.locator('table.tickets-table').first();
  const headers = await table.locator('thead th').count();
  const rows = await table.locator('tbody tr[data-ticket-contract-row]').evaluateAll(items =>
    items.map(row => [row.cells.length, row.querySelector('[data-ticket-field="status"]')?.textContent.trim() || '']));
  expect(rows.length).toBeGreaterThan(2);
  for (const [cells, status] of rows) {
    expect(cells).toBe(headers);
    expect(status).not.toBe('');
  }
}

test('agent opens the dashboard, queue, ticket and time reports without a password', async ({ page }, testInfo) => {
  const errors = trackBrowserErrors(page);
  await openPage(page, loginUrl);
  await testInfo.attach('Ukázkové přihlášení na počítači', { body: await page.screenshot(), contentType: 'image/png' });
  await signIn(page, 'agent');
  await expect(page.locator('#sidebar-user-btn')).toContainText('sarah.mitchell@example.test');
  await testInfo.attach('Přehled agenta na počítači', { body: await page.screenshot(), contentType: 'image/png' });
  await openPage(page, '/index.php?page=tickets');
  await expectFullTicketRows(page);
  await openPage(page, '/index.php?page=tickets&assignment=unassigned');
  await expect(page.locator('[data-ticket-contract-row][data-ticket-id="2"]').first()).toBeAttached();
  await openPage(page, ownTicket);
  await expect(page.getByText(publicReply, { exact: false }).first()).toBeVisible();
  await expect(page.getByText(internalNote, { exact: false }).first()).toBeVisible();
  await openPage(page, anotherTicket);
  await expect(page.getByText(ticketSubjects[1], { exact: true }).filter({ visible: true }).first()).toBeVisible();
  await openPage(page, `/index.php?page=time&${range}`);
  expect(await page.locator('.ledger-table tbody a').count()).toBeGreaterThan(0);
  await openPage(page, `/index.php?page=admin&section=reports&tab=time&${range}`);
  await expect(page.locator('[data-core-workflow-surface="reports"]')).toBeVisible();
  await openPage(page, '/index.php?page=notifications');
  expect(errors).toEqual([]);

  for (const url of [
    '/index.php?page=admin&section=settings', '/index.php?page=admin&section=users',
    '/index.php?page=admin&section=migration-export', '/index.php?page=profile',
    '/index.php?page=microsoft-oauth', '/index.php?page=cron', '/index.php?page=logout',
    '/install.php', '/upgrade.php', '/rescue.php', '/image.php', '/attachment.php',
  ]) {
    const response = await page.request.get(url, { maxRedirects: 0 });
    expect(response.status(), url).toBe(403);
  }
  const csrf = await page.locator('meta[name=csrf-token]').getAttribute('content');
  const writeUrl = '/index.php?page=api&action=quick-create-ticket';
  const write = await page.request.post(writeUrl, { form: { csrf_token: csrf, title: 'TEST-demo-write' } });
  expect(write.status()).toBe(403);
  expect(write.headers()['content-type']).toContain('application/json');
  expect(write.headers()['x-robots-tag']).toContain('noindex');
  expect((await write.json()).success).toBe(false);
  expect((await page.request.get(writeUrl)).status()).toBe(403);
  expect((await page.request.get('/index.php?page=api&action=agent-me', {
    headers: { Authorization: 'Bearer TEST-token' },
  })).status()).toBe(403);
});

test('client reads their own tickets and cannot reply or upload', async ({ page }) => {
  const errors = trackBrowserErrors(page);
  await signIn(page, 'client');
  await expect(page.locator('#sidebar-user-btn')).toContainText('ava.collins@example.test');
  await openPage(page, '/index.php?page=tickets');
  await expectFullTicketRows(page);
  const ticketIds = await page.locator('[data-ticket-contract-row]').evaluateAll(rows =>
    [...new Set(rows.map(row => Number(row.dataset.ticketId)))]);
  expect(ticketIds.length).toBeGreaterThan(2);
  expect(ticketIds.every(id => (id - 1) % 5 === 0)).toBe(true);
  await openPage(page, anotherTicket);
  await expect(page).toHaveURL(/page=tickets/);
  await openPage(page, ownTicket);
  await expect(page.getByText(publicReply, { exact: false }).first()).toBeVisible();
  await expect(page.getByText(internalNote, { exact: false })).toHaveCount(0);
  expect(errors).toEqual([]);

  // The page offers neither a reply form nor an upload, and the server refuses both anyway.
  await expect(page.getByText('This demo is read-only.')).toBeVisible();
  await expect(page.locator('#comment-form, input[type=file]')).toHaveCount(0);
  const csrf = await page.locator('meta[name=csrf-token]').getAttribute('content');
  const reply = { csrf_token: csrf, add_comment: '1', comment: 'TEST-demo-reply' };
  expect((await page.request.post(ownTicket, { form: reply })).status()).toBe(403);
  expect((await page.request.post(ownTicket, { multipart: {
    ...reply, 'comment_attachments[]': { name: 'TEST-demo.txt', mimeType: 'text/plain', buffer: Buffer.from('TEST-demo') },
  } })).status()).toBe(403);

  const html = await (await page.request.get(ownTicket)).text();
  expect(html).toContain(publicReply);
  expect(html).not.toContain('TEST-demo-reply');
  await page.locator('#sidebar-user-btn').click();
  await page.locator('#sidebar-user-menu').getByRole('menuitem', { name: 'Sign out' }).click();
  await expect(page).toHaveURL(/page=login$/);
});

test('login enforces CSRF, fixed accounts and the 8 KiB limit', async ({ request }) => {
  const insufficient = await request.post(loginUrl, { form: { demo_role: 'agent', csrf_token: 'TEST-csrf' } });
  expect(insufficient.status()).toBe(403);
  const password = await request.post(loginUrl, { form: { email: 'test@example.test', password: 'TEST-password' } });
  expect(password.status()).toBe(403);
  const oversized = await request.post(loginUrl, { form: { demo_role: 'agent', csrf_token: 'TEST-'.padEnd(8193, 'x') } });
  expect(oversized.status()).toBe(413);
});

test('running the reset again preserves the fixture tickets, comments and work log', async ({ page }) => {
  await signIn(page, 'agent');
  const snapshot = async () => {
    await openPage(page, '/index.php?page=tickets&sort=newest&page_size=all');
    const tickets = await page.locator('[data-ticket-contract-row] [data-ticket-field="title"]').allTextContents();
    expect(tickets.length).toBeGreaterThan(8);
    await openPage(page, ownTicket);
    const notes = await page.getByText(/We reproduced this|isolated the repeated|profile now connects/).allTextContents();
    expect(notes.length).toBeGreaterThanOrEqual(3);
    const csv = await page.request.get(`/index.php?page=time&${range}&export=csv`);
    expect(csv.status()).toBe(200);
    const ledger = await csv.text();
    expect(ledger.split('\n').length).toBeGreaterThan(10);
    return { tickets, notes, ledger };
  };
  const before = await snapshot();
  execFileSync('docker', ['compose', '-f', 'docker-compose.demo.yml', 'exec', '-T', 'reset', 'php', 'bin/demo-seed.php'], {
    cwd: root,
    timeout: 30_000,
  });
  expect(await snapshot()).toEqual(before);
});

test('mobile demo login and client dashboard at 390 px', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 390, height: 844 });
  const errors = trackBrowserErrors(page);
  await openPage(page, loginUrl);
  await testInfo.attach('Ukázkové přihlášení na mobilu', { body: await page.screenshot(), contentType: 'image/png' });
  await signIn(page, 'client');
  await expect(page.getByRole('main')).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
  await testInfo.attach('Přehled klienta na mobilu', { body: await page.screenshot(), contentType: 'image/png' });
  expect(errors).toEqual([]);
});
