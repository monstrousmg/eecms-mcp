const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const dependencies = require('./package-lock.json').packages;
const byText = new Map();

for (const [location, metadata] of Object.entries(dependencies)) {
  if (!location || metadata.dev) continue;
  const directory = path.join(__dirname, location);
  const notices = fs.readdirSync(directory)
    .filter(name => /^(licen[sc]e|copying|notice)(?:$|[.\-_])/i.test(name))
    .filter(name => fs.statSync(path.join(directory, name)).isFile())
    .sort();
  if (!notices.length) throw new Error('Missing license notice for ' + location);
  for (const filename of notices) {
    const text = fs.readFileSync(path.join(directory, filename), 'utf8').replace(/\r\n/g, '\n')
      .split('\n').map(line => line.trimEnd()).join('\n').trim();
    const label = location.split('node_modules/').at(-1) + '@' + metadata.version;
    if (!byText.has(text)) byText.set(text, new Set());
    byText.get(text).add(label);
  }
}

const blocks = Array.from(byText, ([notice, names]) => [...names].sort().join(', ') + '\n\n' + notice)
  .sort((left, right) => left < right ? -1 : left === right ? 0 : 1);
const thirdParty = 'Third-party notices for MMG ExpressionEngine MCP\n\n'
  + 'The settings interface includes the following third-party packages.\n\n'
  + blocks.join('\n\n' + '-'.repeat(72) + '\n\n') + '\n';
const combined = fs.readFileSync(path.join(root, 'LICENSE'), 'utf8') + '\n' + thirdParty;
const marker = 'MMG_EECMS_LICENSE_NOTICES';
if (combined.split('\n').some(line => line.startsWith(marker))) throw new Error('Unexpected license literal terminator.');
fs.writeFileSync(path.join(root, 'THIRD-PARTY-NOTICES.txt'), thirdParty);
fs.writeFileSync(path.join(root, 'mmg_eecms', 'license-info.php'),
  "<?php\n\ndefined('BASEPATH') || exit;\n\nreturn <<<'"
  + marker + "'\n" + combined + marker + ';\n');
