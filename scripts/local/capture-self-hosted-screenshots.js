const fs = require('fs');
const path = require('path');
const demoFixtures = require('../../bin/demo-fixtures.json');
const { execFileSync } = require('child_process');

process.env.E2E_RUN_ID = process.env.E2E_RUN_ID || 'foxdesk-selfhosted-screenshots';
process.env.E2E_PORT = process.env.E2E_PORT || '8091';
process.env.E2E_ADMIN_EMAIL = process.env.E2E_ADMIN_EMAIL || 'emma.carter@example.test';
process.env.E2E_TMP_DIR = process.env.E2E_TMP_DIR || path.resolve(__dirname, '../../..', '.tmp-foxdesk-selfhosted-screenshots-env');

const { chromium } = require('@playwright/test');
const globalSetup = require('../../tests/e2e/global-setup');
const globalTeardown = require('../../tests/e2e/global-teardown');
const { baseURL, dbContainer, admin } = require('../../tests/e2e/env');

const repoRoot = path.resolve(__dirname, '../..');
const screenshotDir = path.join(repoRoot, 'docs/screenshots');

function dockerExec(container, args, input) {
  return execFileSync('docker', ['exec', '-i', container, ...args], {
    encoding: 'utf8',
    input,
    stdio: ['pipe', 'pipe', 'pipe']
  });
}

function sqlString(value) {
  return `'${String(value).replace(/\\/g, '\\\\').replace(/'/g, "''")}'`;
}

function dbQuery(sql) {
  return dockerExec(dbContainer, [
    'mariadb',
    '-ufoxdesk',
    '-pfoxpass',
    '--batch',
    '--raw',
    'foxdesk'
  ], sql);
}

function firstValue(output) {
  const lines = output.trim().split('\n').filter(Boolean);
  if (lines.length < 2) return '';
  return lines[1].split('\t')[0] || '';
}

function seedDemoData() {
  const now = 'NOW()';
  const agentPassword = '$2y$10$abcdefghijklmnopqrstuuF0I9oWV6x3p4GmD0Yj6Hf8wd2Kx0D5u';

  const { organizations, people, ticketSubjects, summaries, firstTicket } = demoFixtures;
  const agentEmails = [admin.email, people[0][0], people[1][0], people[2][0]];
  const organizationSql = organizations
    .map(([name, email, rate]) => `(${sqlString(name)}, ${sqlString(email)}, ${rate.toFixed(2)}, 1, ${now})`)
    .join(',\n      ');
  const peopleSql = people
    .map(([email, firstName, lastName, role, costRate, billableRate]) =>
      `(${sqlString(email)}, '${agentPassword}', ${sqlString(firstName)}, ${sqlString(lastName)}, ${sqlString(role)}, ${costRate.toFixed(2)}, ${billableRate.toFixed(2)}, 1, ${now})`)
    .join(',\n      ');

  const orgId = index => `(SELECT id FROM organizations WHERE name = ${sqlString(organizations[index][0])} LIMIT 1)`;
  const userId = email => `(SELECT id FROM users WHERE email = ${sqlString(email)} LIMIT 1)`;
  const statusId = slug => `(SELECT id FROM statuses WHERE slug = ${sqlString(slug)} LIMIT 1)`;
  const priorityId = slug => `(SELECT id FROM priorities WHERE slug = ${sqlString(slug)} LIMIT 1)`;
  const typeId = slug => `(SELECT id FROM ticket_types WHERE slug = ${sqlString(slug)} LIMIT 1)`;

  const tickets = ticketSubjects.map((title, index) => {
    const number = String(index + 1).padStart(4, '0');
    const hash = `demo${number}`;
    const orgIndex = index % organizations.length;
    const status = index < 9 ? 'new' : index < 24 ? 'processing' : index < 30 ? 'waiting' : 'done';
    const priority = index % 11 === 0 ? 'urgent' : index % 4 === 0 ? 'high' : 'medium';
    const source = index % 5 === 0 ? 'agent' : index % 2 === 0 ? 'email' : 'web';
    const assignee = status === 'new' ? 'NULL' : userId(agentEmails[index % agentEmails.length]);
    const createdDays = Math.min(59, index + 1);
    const updatedHours = 1 + (index * 7) % 72;
    const dueDate = status === 'done' ? 'NULL' : `DATE_ADD(CURDATE(), INTERVAL ${1 + index % 9} DAY)`;
    const description = index === 0
      ? firstTicket.description
      : `<p>${title}. Please keep the request, work notes, and client-facing result together.</p>`;
    return `(${sqlString(hash)}, ${sqlString(title)}, ${sqlString(description)}, ${sqlString(index % 7 === 0 ? 'bug' : 'general')}, ${priorityId(priority)}, ${userId(people[3][0])}, ${orgId(orgIndex)}, ${statusId(status)}, ${typeId(index % 7 === 0 ? 'bug' : 'general')}, ${sqlString(source)}, ${assignee}, ${sqlString(`demo,${source},${priority}`)}, DATE_SUB(NOW(), INTERVAL ${createdDays} DAY), DATE_SUB(NOW(), INTERVAL ${updatedHours} HOUR), ${dueDate})`;
  }).join(',\n      ');

  const comments = firstTicket.comments.map(({ text, staff, internal, minutes }, index) => {
    const author = userId(people[staff ? 0 : 3][0]);
    return `((SELECT id FROM tickets WHERE hash = 'demo0001'), ${author}, ${sqlString(`<p>${text}</p>`)}, ${internal}, ${minutes}, DATE_SUB(NOW(), INTERVAL ${firstTicket.comments.length - index} DAY))`;
  });
  for (let index = 1; index < ticketSubjects.length; index += 1) {
    const hash = `demo${String(index + 1).padStart(4, '0')}`;
    const author = index % 3 === 0 ? people[3][0] : agentEmails[index % agentEmails.length];
    const internal = index % 3 === 0 ? 0 : 1;
    comments.push(`((SELECT id FROM tickets WHERE hash = ${sqlString(hash)}), ${userId(author)}, ${sqlString(`<p>${summaries[index % summaries.length]}.</p>`)}, ${internal}, 0, DATE_SUB(NOW(), INTERVAL ${1 + index % 28} DAY))`);
  }

  const timeEntries = [];
  for (let index = 0; index < 34; index += 1) {
    const hash = `demo${String(index + 1).padStart(4, '0')}`;
    const entryCount = index < 18 ? 3 : 2;
    for (let entry = 0; entry < entryCount; entry += 1) {
      const duration = 24 + ((index * 17 + entry * 13) % 74);
      const dayOffset = (index * 2 + entry * 3) % 30;
      const hour = 8 + ((index + entry) % 8);
      const startedAt = `DATE_ADD(DATE_SUB(CURDATE(), INTERVAL ${dayOffset} DAY), INTERVAL ${hour} HOUR)`;
      const agentEmail = agentEmails[(index + entry) % agentEmails.length];
      const rate = organizations[index % organizations.length][2];
      const cost = agentEmail === admin.email ? 45 : 35 + ((index + entry) % 3) * 3;
      timeEntries.push(`((SELECT id FROM tickets WHERE hash = ${sqlString(hash)}), ${userId(agentEmail)}, ${startedAt}, DATE_ADD(${startedAt}, INTERVAL ${duration} MINUTE), ${duration}, 1, ${rate.toFixed(2)}, ${cost.toFixed(2)}, 1, ${sqlString(summaries[(index + entry) % summaries.length])}, ${startedAt})`);
    }
  }
  timeEntries.push(`((SELECT id FROM tickets WHERE hash = 'demo0002'), ${userId(admin.email)}, DATE_SUB(NOW(), INTERVAL 27 MINUTE), NULL, 0, 1, 95.00, 45.00, 0, 'Preparing the approved onboarding checklist', NOW())`);

  dbQuery(`
    UPDATE settings SET setting_value = 'FoxDesk' WHERE setting_key = 'app_name';
    INSERT INTO settings (setting_key, setting_value) VALUES ('currency', 'EUR')
    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);
    UPDATE users SET first_name = 'Emma', last_name = 'Carter', cost_rate = 45.00, billable_rate = 110.00 WHERE email = ${sqlString(admin.email)};

    INSERT INTO organizations (name, contact_email, billable_rate, is_active, created_at)
    VALUES
      ${organizationSql};

    INSERT INTO users (email, password, first_name, last_name, role, cost_rate, billable_rate, is_active, created_at)
    VALUES
      ${peopleSql};

    INSERT INTO tickets (hash, title, description, type, priority_id, user_id, organization_id, status_id, ticket_type_id, source, assignee_id, tags, created_at, updated_at, due_date)
    VALUES
      ${tickets};

    INSERT INTO comments (ticket_id, user_id, content, is_internal, time_spent, created_at)
    VALUES
      ${comments.join(',\n      ')};

    INSERT INTO ticket_time_entries (ticket_id, user_id, started_at, ended_at, duration_minutes, is_billable, billable_rate, cost_rate, is_manual, summary, created_at)
    VALUES
      ${timeEntries.join(',\n      ')};
  `);

  return firstValue(dbQuery("SELECT id FROM tickets WHERE hash = 'demo0001' LIMIT 1;"));
}

async function login(page) {
  await page.goto(`${baseURL}/index.php?page=login`, { waitUntil: 'domcontentloaded' });
  await page.fill('input[name="email"]', admin.email);
  await page.fill('input[name="password"]', admin.password);
  await Promise.all([
    page.waitForLoadState('networkidle'),
    page.click('button[type="submit"]')
  ]);
}

async function capturePage(browser, name, theme, urlPath, viewport = { width: 1440, height: 1000 }) {
  const context = await browser.newContext({
    viewport,
    deviceScaleFactor: 1,
    baseURL
  });
  await context.addInitScript(selectedTheme => {
    localStorage.setItem('theme', selectedTheme);
  }, theme);
  const page = await context.newPage();
  await login(page);
  await page.goto(`${baseURL}${urlPath}`, { waitUntil: 'networkidle' });
  await page.evaluate(() => window.scrollTo(0, 0));
  await page.waitForTimeout(100);

  const state = await page.evaluate(() => ({
    url: window.location.href,
    title: document.title,
    h1: document.querySelector('h1')?.textContent?.trim() || '',
    brokenImages: Array.from(document.images)
      .filter(img => img.currentSrc && img.naturalWidth === 0)
      .map(img => img.currentSrc),
    overflowX: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1
  }));

  if (state.brokenImages.length > 0) {
    throw new Error(`${name} ${theme} has broken images: ${state.brokenImages.join(', ')}`);
  }
  if (state.overflowX) {
    throw new Error(`${name} ${theme} has horizontal overflow`);
  }

  const outputPath = path.join(screenshotDir, `${name}-${theme}.png`);
  await page.screenshot({ path: outputPath, fullPage: false });
  await context.close();
  return { name, theme, path: outputPath, state };
}

async function main() {
  fs.mkdirSync(screenshotDir, { recursive: true });
  await globalSetup();
  const results = [];

  try {
    const ticketId = seedDemoData();
    const browser = await chromium.launch();
    for (const theme of ['light', 'dark']) {
      results.push(await capturePage(browser, 'dashboard', theme, '/index.php?page=work'));
      results.push(await capturePage(browser, 'tickets', theme, '/index.php?page=tickets'));
      results.push(await capturePage(browser, 'ticket-detail', theme, `/index.php?page=ticket&id=${encodeURIComponent(ticketId)}`));
      results.push(await capturePage(browser, 'reports', theme, '/index.php?page=admin&section=reports&tab=time&period=this_month'));
      results.push(await capturePage(browser, 'clients', theme, '/index.php?page=admin&section=organizations'));
    }
    results.push(await capturePage(browser, 'ticket-detail-mobile', 'light', `/index.php?page=ticket&id=${encodeURIComponent(ticketId)}`, { width: 390, height: 844 }));
    await browser.close();
  } finally {
    await globalTeardown();
  }

  console.log(JSON.stringify({ results }, null, 2));
}

main().catch(error => {
  console.error(error);
  process.exit(1);
});
