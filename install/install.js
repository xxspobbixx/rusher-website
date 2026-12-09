// Installer: "Verbindung testen" (Schritt 3) per Fetch, ohne Neuladen.
document.addEventListener('DOMContentLoaded', function () {
  var btn = document.getElementById('dbTestBtn');
  var form = document.getElementById('dbForm');
  var out = document.getElementById('dbTestResult');
  if (!btn || !form || !out) {
    return;
  }
  btn.addEventListener('click', function () {
    out.textContent = 'Teste Verbindung …';
    out.className = 'muted small';
    var data = new FormData(form);
    fetch('test-db.php', { method: 'POST', body: data, credentials: 'same-origin' })
      .then(function (res) { return res.json(); })
      .then(function (json) {
        if (json.ok) {
          var msg = '✓ Verbindung ok' + (json.version ? ' (MySQL/MariaDB ' + json.version + ')' : '') + '.';
          if (json.db === 'exists') {
            msg += ' Datenbank existiert und ist erreichbar.';
          }
          if (json.rights === 'ok') {
            msg += ' Tabellen anlegen ist erlaubt (Rechte-Test bestanden).';
          }
          if (json.db_hint) {
            msg += ' ' + json.db_hint;
          }
          out.textContent = msg;
          out.className = 'badge-ok small';
        } else {
          out.textContent = '✗ ' + (json.error || 'Verbindung fehlgeschlagen.');
          out.className = 'badge-fail small';
        }
      })
      .catch(function () {
        out.textContent = '✗ Test konnte nicht ausgeführt werden (Server antwortet nicht).';
        out.className = 'badge-fail small';
      });
  });
});
