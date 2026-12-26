const fs = require('node:fs');
const assert = require('node:assert/strict');
for (const folder of ['.', 'admin']) {
    const rules = fs.readFileSync(folder + '/.htaccess','utf8');
    assert.match(rules,/DirectoryIndex index\.php/);
    assert.match(rules,/Options -Indexes/);
}
for (const folder of ['database','includes','config','tools','tests','docs']) {
    assert.equal(fs.readFileSync(folder + '/.htaccess','utf8').trim(),'Require all denied');
}
assert(fs.existsSync('INSTALAR_PERMISOS_XAMPP.command'));
