const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../mmg_eecms/assets');
const end = 'MMG_EECMS_SETTINGS_ASSET';

fs.mkdirSync(root, { recursive: true });
for (const filename of ['admin.css', 'admin.js']) {
  const bytes = fs.readFileSync(path.join(__dirname, 'build', filename), 'utf8');
  if (bytes.split('\n').some(line => line.startsWith(end))) {
    throw new Error('Settings bundle contains its PHP literal terminator.');
  }
  // Package static content as data so older signed updaters can install these files.
  fs.writeFileSync(path.join(root, filename + '.php'),
    "<?php\n\ndefined('BASEPATH') || exit;\n\nreturn <<<'"
    + end + "'\n" + bytes + '\n' + end + ';\n');
}
