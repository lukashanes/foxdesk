// The small "escape for HTML" helpers in the interface build markup as strings,
// and their result also lands inside attribute values (aria-label, title, href).
// A quote must therefore never come back unescaped: a ticket subject or a
// sender name is written by people outside the team.
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const root = path.join(__dirname, '..');
const helpers = [
  ['includes/header.php', 'esc'],
  ['pages/notifications.php', 'esc'],
  ['pages/admin/organizations.php', 'escHtml'],
  ['assets/js/app-footer.js', 'escHtml'],
  ['assets/js/chip-select.js', '_escHtml'],
  ['assets/js/ticket-detail.js', 'escapeHtml'],
  ['assets/js/upload-preview.js', 'escapeHtml'],
];

// What a browser does for textContent -> innerHTML: only &, < and > change.
const fakeDocument = {
  createElement() {
    let text = '';
    return {
      set textContent(value) { text = String(value); },
      get innerHTML() {
        return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
      },
    };
  },
};

function extract(source, name) {
  const start = source.indexOf('function ' + name + '(');
  if (start < 0) return null;
  let depth = 0;
  for (let i = source.indexOf('{', start); i < source.length; i++) {
    if (source[i] === '{') depth++;
    if (source[i] === '}' && --depth === 0) return source.slice(start, i + 1);
  }
  return null;
}

let failures = 0;
const hostile = 'x" onmouseover="alert(1)" y=\'z\' <b>&';
for (const [file, name] of helpers) {
  const code = extract(fs.readFileSync(path.join(root, file), 'utf8'), name);
  if (!code) {
    console.log('FAIL ' + file + ': helper ' + name + ' not found');
    failures++;
    continue;
  }
  const escaped = vm.runInNewContext('(' + code + ')', { document: fakeDocument })(hostile);
  const ok = !/["'<>]/.test(escaped) && escaped.includes('&quot;') && escaped.includes('&#39;') && escaped.includes('&lt;b&gt;&amp;');
  console.log((ok ? 'ok   ' : 'FAIL ') + file + ': ' + name + ' escapes quotes and markup');
  failures += ok ? 0 : 1;
}

if (failures > 0) {
  console.log('JS escape helpers test FAILED (' + failures + ')');
  process.exit(1);
}
console.log('JS escape helpers test passed');
