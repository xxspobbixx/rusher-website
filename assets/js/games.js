// v7.0: 12 Mini-Spiele — reines Vanilla-JS, keine externen Libs.
// Jedes Spiel meldet seinen Punktestand per fetch an games.php (action=score),
// dort gibt es max. +10 Punkte je Spiel und Tag (serverseitig geprüft).
(function () {
  'use strict';
  var area = document.getElementById('gameArea');
  if (!area) { return; }
  var game = area.getAttribute('data-game') || '';
  var csrf = area.getAttribute('data-csrf') || '';
  var msg = document.getElementById('gameMsg');

  function showMsg(text, ok) {
    if (!msg) { return; }
    msg.style.display = 'block';
    msg.textContent = text;
    msg.className = ok ? 'alert' : 'alert alert-error';
  }
  function submitScore(score) {
    var fd = new FormData();
    fd.append('csrf_token', csrf);
    fd.append('action', 'score');
    fd.append('game', game);
    fd.append('score', String(Math.max(0, Math.round(score))));
    fetch('games.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) { showMsg(d.msg || d.error || '', !!d.ok); })
      .catch(function () { showMsg('Punktestand konnte nicht gespeichert werden.', false); });
  }
  function el(html) {
    var d = document.createElement('div');
    d.innerHTML = html;
    return d.firstChild;
  }
  function btn(label, fn) {
    var b = el('<button class="btn btn-small" type="button">' + label + '</button>');
    b.addEventListener('click', fn);
    return b;
  }

  /* ---------- 1. Tic-Tac-Toe (gegen Zufalls-KI) ---------- */
  function initTicTacToe() {
    var board = ['', '', '', '', '', '', '', '', ''];
    var over = false;
    var grid = el('<div class="ttt-grid"></div>');
    var status = el('<p class="muted">Du bist X — klicke ein Feld.</p>');
    function win(b) {
      var lines = [[0, 1, 2], [3, 4, 5], [6, 7, 8], [0, 3, 6], [1, 4, 7], [2, 5, 8], [0, 4, 8], [2, 4, 6]];
      for (var i = 0; i < lines.length; i++) {
        var l = lines[i];
        if (b[l[0]] && b[l[0]] === b[l[1]] && b[l[0]] === b[l[2]]) { return b[l[0]]; }
      }
      return null;
    }
    function render() {
      grid.innerHTML = '';
      board.forEach(function (v, i) {
        var c = el('<button type="button" class="ttt-cell">' + (v || '&nbsp;') + '</button>');
        c.addEventListener('click', function () {
          if (over || board[i]) { return; }
          board[i] = 'X';
          var w = win(board);
          if (w) { over = true; status.textContent = 'Gewonnen! +100 Punkte.'; render(); submitScore(100); return; }
          if (board.indexOf('') === -1) { over = true; status.textContent = 'Unentschieden! +50 Punkte.'; render(); submitScore(50); return; }
          var free = [];
          board.forEach(function (v2, j) { if (!v2) { free.push(j); } });
          board[free[Math.floor(Math.random() * free.length)]] = 'O';
          w = win(board);
          if (w) { over = true; status.textContent = 'Die KI gewinnt. +10 Punkte fürs Mitspielen.'; render(); submitScore(10); return; }
          if (board.indexOf('') === -1) { over = true; status.textContent = 'Unentschieden! +50 Punkte.'; render(); submitScore(50); return; }
          render();
        });
        grid.appendChild(c);
      });
    }
    render();
    area.appendChild(status); area.appendChild(grid);
    area.appendChild(btn('Neustart', function () { board = ['', '', '', '', '', '', '', '', '']; over = false; status.textContent = 'Du bist X — klicke ein Feld.'; render(); }));
  }

  /* ---------- 2. Snake ---------- */
  function initSnake() {
    var cv = el('<canvas width="300" height="300" class="game-canvas"></canvas>');
    var ctx = cv.getContext('2d');
    var status = el('<p class="muted">Pfeiltasten/WASD steuern. Jeder Apfel = 10 Punkte.</p>');
    var snake = [{ x: 7, y: 7 }], dir = { x: 1, y: 0 }, apple = { x: 10, y: 7 }, score = 0, timer = null, alive = true;
    function draw() {
      ctx.fillStyle = '#111'; ctx.fillRect(0, 0, 300, 300);
      ctx.fillStyle = '#e11d48'; ctx.fillRect(apple.x * 20, apple.y * 20, 20, 20);
      ctx.fillStyle = '#16a34a';
      snake.forEach(function (s) { ctx.fillRect(s.x * 20, s.y * 20, 19, 19); });
    }
    function step() {
      if (!alive) { return; }
      var head = { x: snake[0].x + dir.x, y: snake[0].y + dir.y };
      if (head.x < 0 || head.y < 0 || head.x > 14 || head.y > 14 || snake.some(function (s) { return s.x === head.x && s.y === head.y; })) {
        alive = false; clearInterval(timer);
        status.textContent = 'Game Over! Punktestand: ' + score;
        submitScore(score); return;
      }
      snake.unshift(head);
      if (head.x === apple.x && head.y === apple.y) {
        score += 10;
        status.textContent = 'Punkte: ' + score;
        apple = { x: Math.floor(Math.random() * 15), y: Math.floor(Math.random() * 15) };
      } else { snake.pop(); }
      draw();
    }
    document.addEventListener('keydown', function (e) {
      var k = e.key.toLowerCase();
      if (k === 'arrowup' || k === 'w') { dir = { x: 0, y: -1 }; }
      if (k === 'arrowdown' || k === 's') { dir = { x: 0, y: 1 }; }
      if (k === 'arrowleft' || k === 'a') { dir = { x: -1, y: 0 }; }
      if (k === 'arrowright' || k === 'd') { dir = { x: 1, y: 0 }; }
    });
    draw();
    timer = setInterval(step, 160);
    area.appendChild(status); area.appendChild(cv);
    area.appendChild(btn('Neustart', function () { location.reload(); }));
  }

  /* ---------- 3. Memory ---------- */
  function initMemory() {
    var symbols = ['🎮', '🐶', '🔥', '⭐', '🚀', '🎡'];
    var deck = symbols.concat(symbols).sort(function () { return Math.random() - 0.5; });
    var open = [], matched = 0, flips = 0, lock = false;
    var status = el('<p class="muted">Finde alle 6 Paare. Weniger Züge = mehr Punkte.</p>');
    var grid = el('<div class="memory-grid"></div>');
    deck.forEach(function (sym, i) {
      var c = el('<button type="button" class="memory-card">?</button>');
      c.addEventListener('click', function () {
        if (lock || c.classList.contains('open') || c.classList.contains('done')) { return; }
        c.textContent = sym; c.classList.add('open'); open.push({ el: c, sym: sym }); flips++;
        if (open.length === 2) {
          if (open[0].sym === open[1].sym) {
            open.forEach(function (o) { o.el.classList.add('done'); });
            matched++; open = [];
            if (matched === 6) {
              var score = Math.max(10, 120 - flips * 2);
              status.textContent = 'Geschafft in ' + flips + ' Zügen! Punktestand: ' + score;
              submitScore(score);
            }
          } else {
            lock = true;
            var pair = open; open = [];
            setTimeout(function () {
              pair.forEach(function (o) { o.el.textContent = '?'; o.el.classList.remove('open'); });
              lock = false;
            }, 800);
          }
        }
      });
      grid.appendChild(c);
    });
    area.appendChild(status); area.appendChild(grid);
  }

  /* ---------- 4. 2048 ---------- */
  function init2048() {
    var b = [[0, 0, 0, 0], [0, 0, 0, 0], [0, 0, 0, 0], [0, 0, 0, 0]];
    var status = el('<p class="muted">Pfeiltasten schieben die Steine. Größter Stein = Punktestand.</p>');
    var grid = el('<div class="n2048-grid"></div>');
    function spawn() {
      var free = [];
      b.forEach(function (row, y) { row.forEach(function (v, x) { if (!v) { free.push([x, y]); } }); });
      if (!free.length) { return; }
      var c = free[Math.floor(Math.random() * free.length)];
      b[c[1]][c[0]] = Math.random() < 0.9 ? 2 : 4;
    }
    function slide(row) {
      var r = row.filter(function (v) { return v; });
      for (var i = 0; i < r.length - 1; i++) {
        if (r[i] === r[i + 1]) { r[i] *= 2; r.splice(i + 1, 1); }
      }
      while (r.length < 4) { r.push(0); }
      return r;
    }
    function maxTile() { var m = 0; b.forEach(function (row) { row.forEach(function (v) { m = Math.max(m, v); }); }); return m; }
    function render() {
      grid.innerHTML = '';
      b.forEach(function (row) {
        row.forEach(function (v) {
          grid.appendChild(el('<div class="n2048-cell">' + (v || '') + '</div>'));
        });
      });
      status.textContent = 'Größter Stein: ' + maxTile() + ' — Punktestand: ' + maxTile();
    }
    function move(dx, dy) {
      var moved = false;
      for (var k = 0; k < 4; k++) {
        var line = [];
        for (var i = 0; i < 4; i++) { line.push(dx !== 0 ? b[k][i] : b[i][k]); }
        if (dx < 0 || dy < 0) { line = slide(line); } else { line = slide(line.reverse()).reverse(); }
        for (var j = 0; j < 4; j++) {
          var old = dx !== 0 ? b[k][j] : b[j][k];
          if (old !== line[j]) { moved = true; }
          if (dx !== 0) { b[k][j] = line[j]; } else { b[j][k] = line[j]; }
        }
      }
      if (moved) { spawn(); render(); submitScore(maxTile()); }
    }
    document.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowLeft') { move(-1, 0); }
      if (e.key === 'ArrowRight') { move(1, 0); }
      if (e.key === 'ArrowUp') { move(0, -1); }
      if (e.key === 'ArrowDown') { move(0, 1); }
    });
    spawn(); spawn(); render();
    area.appendChild(status); area.appendChild(grid);
    area.appendChild(el('<p class="muted small">Tipp: Pfeiltasten benutzen. Der Punktestand wird bei jedem Zug gespeichert.</p>'));
  }

  /* ---------- 5. Minesweeper (9x9, 10 Minen) ---------- */
  function initMinesweeper() {
    var N = 9, MINES = 10, mines = {}, revealed = 0, over = false;
    var status = el('<p class="muted">Klicke Felder auf, Rechtsklick = Flagge. 10 Minen versteckt.</p>');
    var grid = el('<div class="mines-grid"></div>');
    var cells = [];
    while (Object.keys(mines).length < MINES) { mines[Math.floor(Math.random() * N * N)] = true; }
    function neighbors(i) {
      var x = i % N, y = Math.floor(i / N), out = [];
      for (var dy = -1; dy <= 1; dy++) { for (var dx = -1; dx <= 1; dx++) {
        if (!dx && !dy) { continue; }
        var nx = x + dx, ny = y + dy;
        if (nx >= 0 && nx < N && ny >= 0 && ny < N) { out.push(ny * N + nx); }
      } }
      return out;
    }
    function countMines(i) { return neighbors(i).filter(function (j) { return mines[j]; }).length; }
    function reveal(i) {
      var c = cells[i];
      if (!c || c.classList.contains('open') || c.classList.contains('flag') || over) { return; }
      c.classList.add('open'); revealed++;
      if (mines[i]) {
        c.textContent = '💣'; over = true;
        status.textContent = 'BOOM! Mine getroffen. Punktestand: ' + revealed;
        submitScore(revealed); return;
      }
      var n = countMines(i);
      c.textContent = n || '';
      if (n === 0) { neighbors(i).forEach(reveal); }
      if (revealed === N * N - MINES) {
        over = true; status.textContent = 'Gewonnen! Alle Felder aufgedeckt. Punktestand: 100';
        submitScore(100);
      }
    }
    for (var i = 0; i < N * N; i++) {
      (function (idx) {
        var c = el('<button type="button" class="mines-cell"></button>');
        c.addEventListener('click', function () { reveal(idx); });
        c.addEventListener('contextmenu', function (e) { e.preventDefault(); c.classList.toggle('flag'); c.textContent = c.classList.contains('flag') ? '🚩' : ''; });
        cells.push(c); grid.appendChild(c);
      })(i);
    }
    area.appendChild(status); area.appendChild(grid);
  }

  /* ---------- 6. Flappy Bird ---------- */
  function initFlappy() {
    var cv = el('<canvas width="300" height="400" class="game-canvas"></canvas>');
    var ctx = cv.getContext('2d');
    var status = el('<p class="muted">Klicken oder Leertaste = flattern. Jede Röhre = 10 Punkte.</p>');
    var y = 200, vy = 0, pipes = [], score = 0, frame = 0, over = false, timer = null;
    function draw() {
      ctx.fillStyle = '#7ec8e3'; ctx.fillRect(0, 0, 300, 400);
      ctx.fillStyle = '#16a34a';
      pipes.forEach(function (p) {
        ctx.fillRect(p.x, 0, 40, p.gapY);
        ctx.fillRect(p.x, p.gapY + 110, 40, 400 - p.gapY - 110);
      });
      ctx.fillStyle = '#f59e0b'; ctx.beginPath(); ctx.arc(60, y, 14, 0, Math.PI * 2); ctx.fill();
      ctx.fillStyle = '#111'; ctx.font = '20px sans-serif'; ctx.fillText('Punkte: ' + score, 10, 24);
    }
    function step() {
      if (over) { return; }
      frame++;
      vy += 0.5; y += vy;
      if (frame % 90 === 0) { pipes.push({ x: 300, gapY: 60 + Math.random() * 180, passed: false }); }
      pipes.forEach(function (p) {
        p.x -= 3;
        if (!p.passed && p.x < 46) { p.passed = true; score += 10; status.textContent = 'Punkte: ' + score; }
      });
      pipes = pipes.filter(function (p) { return p.x > -50; });
      if (y > 386 || y < 0 || pipes.some(function (p) { return p.x < 74 && p.x + 40 > 46 && (y - 14 < p.gapY || y + 14 > p.gapY + 110); })) {
        over = true; clearInterval(timer);
        status.textContent = 'Game Over! Punktestand: ' + score;
        submitScore(score);
      }
      draw();
    }
    function flap() { if (!over) { vy = -8; } }
    cv.addEventListener('click', flap);
    document.addEventListener('keydown', function (e) { if (e.code === 'Space') { e.preventDefault(); flap(); } });
    timer = setInterval(step, 30);
    area.appendChild(status); area.appendChild(cv);
  }

  /* ---------- 7. Schere Stein Papier (Best of 5) ---------- */
  function initRps() {
    var choices = ['Schere', 'Stein', 'Papier'];
    var wins = 0, losses = 0, round = 0;
    var status = el('<p class="muted">Best of 5 gegen die KI. Jeder Sieg = 20 Punkte.</p>');
    var row = el('<div></div>');
    choices.forEach(function (c) {
      row.appendChild(btn(c, function () {
        if (round >= 5) { return; }
        var ai = choices[Math.floor(Math.random() * 3)];
        round++;
        var win = (c === 'Stein' && ai === 'Schere') || (c === 'Schere' && ai === 'Papier') || (c === 'Papier' && ai === 'Stein');
        if (c !== ai && win) { wins++; }
        if (c !== ai && !win) { losses++; }
        status.textContent = 'Runde ' + round + '/5: Du ' + c + ' vs. KI ' + ai + ' — Stand ' + wins + ':' + losses;
        if (round === 5) {
          var score = wins * 20;
          status.textContent += wins > losses ? ' — Du gewinnst! Punktestand: ' + score : ' — Die KI gewinnt. Punktestand: ' + score;
          submitScore(score);
        }
      }));
    });
    area.appendChild(status); area.appendChild(row);
  }

  /* ---------- 8. Reaktionszeit ---------- */
  function initReaction() {
    var box = el('<button type="button" class="reaction-box">Klicken zum Starten</button>');
    var state = 'idle', t0 = 0, timer = null, best = null;
    box.addEventListener('click', function () {
      if (state === 'idle') {
        state = 'wait'; box.textContent = 'Warten auf GRÜN …'; box.style.background = '#e11d48';
        timer = setTimeout(function () {
          state = 'go'; box.textContent = 'JETZT KLICKEN!'; box.style.background = '#16a34a'; t0 = Date.now();
        }, 1000 + Math.random() * 3000);
      } else if (state === 'wait') {
        clearTimeout(timer); state = 'idle'; box.textContent = 'Zu früh! Nochmal klicken.'; box.style.background = '';
      } else if (state === 'go') {
        var ms = Date.now() - t0;
        var score = Math.max(0, 1000 - ms);
        best = best === null ? ms : Math.min(best, ms);
        box.textContent = ms + ' ms — Beste: ' + best + ' ms. Klicken für neue Runde.';
        box.style.background = ''; state = 'idle';
        submitScore(score);
      }
    });
    area.appendChild(box);
    area.appendChild(el('<p class="muted small">Schneller = mehr Punkte (1000 ms minus deine Zeit).</p>'));
  }

  /* ---------- 9. Mathe-Rennen ---------- */
  function initMathRace() {
    var correct = 0, asked = 0, answer = 0, timeLeft = 30, timer = null, over = false;
    var status = el('<p class="muted">10 Aufgaben in 30 Sekunden. Jede richtige Antwort = 10 Punkte.</p>');
    var q = el('<p class="game-question"></p>');
    var input = el('<input type="number" inputmode="numeric" placeholder="Antwort">');
    function next() {
      if (asked >= 10 || over) { return; }
      var a = 2 + Math.floor(Math.random() * 12), b = 2 + Math.floor(Math.random() * 12);
      var op = ['+', '-', '×'][Math.floor(Math.random() * 3)];
      answer = op === '+' ? a + b : op === '-' ? a - b : a * b;
      q.textContent = a + ' ' + op + ' ' + b + ' = ?';
      asked++;
    }
    function end() {
      if (over) { return; }
      over = true; clearInterval(timer);
      var score = correct * 10;
      status.textContent = 'Zeit um! ' + correct + ' von 10 richtig. Punktestand: ' + score;
      submitScore(score);
    }
    input.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter' || over) { return; }
      if (parseInt(input.value, 10) === answer) { correct++; }
      input.value = '';
      if (asked >= 10) { end(); } else { next(); }
    });
    timer = setInterval(function () {
      timeLeft--;
      status.textContent = 'Noch ' + timeLeft + ' Sekunden — ' + correct + ' richtig von ' + asked + ' Aufgaben.';
      if (timeLeft <= 0) { end(); }
    }, 1000);
    next();
    area.appendChild(status); area.appendChild(q); area.appendChild(input);
  }

  /* ---------- 10. Worträtsel ---------- */
  function initWordPuzzle() {
    var words = ['GAMING', 'STREAM', 'SQUAD', 'COMMUNITY', 'ZOCKER'];
    var idx = 0, score = 0;
    var status = el('<p class="muted">Entschlüssele die Wörter. Jedes Wort = 20 Punkte.</p>');
    var scrambled = el('<p class="game-question"></p>');
    var input = el('<input type="text" maxlength="20" placeholder="Wort eingeben">');
    function scramble(w) {
      var arr = w.split('');
      for (var i = arr.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)); var t = arr[i]; arr[i] = arr[j]; arr[j] = t; }
      return arr.join(' ');
    }
    function next() {
      if (idx >= words.length) {
        status.textContent = 'Fertig! Punktestand: ' + score + ' von 100.';
        submitScore(score); return;
      }
      scrambled.textContent = scramble(words[idx]);
      input.value = ''; input.focus();
    }
    input.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') { return; }
      if (input.value.trim().toUpperCase() === words[idx]) { score += 20; status.textContent = 'Richtig! +20 Punkte.'; }
      else { status.textContent = 'Leider falsch — es war „' + words[idx] + '“.'; }
      idx++; next();
    });
    next();
    area.appendChild(status); area.appendChild(scrambled); area.appendChild(input);
  }

  /* ---------- 11. Tower Defense (einfach) ---------- */
  function initTowerDefense() {
    var cv = el('<canvas width="400" height="240" class="game-canvas"></canvas>');
    var ctx = cv.getContext('2d');
    var status = el('<p class="muted">Klicke neben den Weg, um einen Turm zu bauen (max. 5). 3 Wellen — jeder besiegte Gegner = 10 Punkte.</p>');
    var towers = [], enemies = [], wave = 0, kills = 0, lives = 5, timer = null, over = false;
    var PATH_Y = 120;
    function spawnWave() {
      wave++;
      for (var i = 0; i < 4 + wave * 2; i++) {
        enemies.push({ x: -i * 40, y: PATH_Y, hp: wave, speed: 1 + wave * 0.2 });
      }
      status.textContent = 'Welle ' + wave + ' von 3 — Kills: ' + kills + ' · Leben: ' + lives;
    }
    cv.addEventListener('click', function (e) {
      if (towers.length >= 5 || over) { return; }
      var r = cv.getBoundingClientRect();
      var x = e.clientX - r.left, y = e.clientY - r.top;
      if (Math.abs(y - PATH_Y) < 30) { return; }
      towers.push({ x: x, y: y, cd: 0 });
    });
    function step() {
      if (over) { return; }
      enemies.forEach(function (en) { en.x += en.speed; });
      towers.forEach(function (t) {
        if (t.cd > 0) { t.cd--; return; }
        var target = null;
        enemies.forEach(function (en) {
          var d = Math.hypot(en.x - t.x, en.y - t.y);
          if (d < 70 && !target) { target = en; }
        });
        if (target) { target.hp--; t.cd = 20; if (target.hp <= 0) { kills++; } }
      });
      enemies = enemies.filter(function (en) {
        if (en.hp <= 0) { return false; }
        if (en.x > 400) { lives--; status.textContent = 'Welle ' + wave + ' — Kills: ' + kills + ' · Leben: ' + lives; return false; }
        return true;
      });
      if (lives <= 0) { over = true; clearInterval(timer); status.textContent = 'Game Over! Kills: ' + kills + ' — Punktestand: ' + kills * 10; submitScore(kills * 10); }
      else if (enemies.length === 0) {
        if (wave >= 3) { over = true; clearInterval(timer); status.textContent = 'Alle Wellen geschafft! Kills: ' + kills + ' — Punktestand: ' + kills * 10; submitScore(kills * 10); }
        else { spawnWave(); }
      }
      ctx.fillStyle = '#111'; ctx.fillRect(0, 0, 400, 240);
      ctx.fillStyle = '#333'; ctx.fillRect(0, PATH_Y - 20, 400, 40);
      ctx.fillStyle = '#2563eb';
      towers.forEach(function (t) { ctx.beginPath(); ctx.arc(t.x, t.y, 12, 0, Math.PI * 2); ctx.fill(); });
      ctx.fillStyle = '#e11d48';
      enemies.forEach(function (en) { ctx.beginPath(); ctx.arc(en.x, en.y, 10, 0, Math.PI * 2); ctx.fill(); });
    }
    spawnWave();
    timer = setInterval(step, 40);
    area.appendChild(status); area.appendChild(cv);
  }

  /* ---------- 12. Tetris (einfach) ---------- */
  function initTetris() {
    var cv = el('<canvas width="200" height="400" class="game-canvas"></canvas>');
    var ctx = cv.getContext('2d');
    var status = el('<p class="muted">Pfeiltasten: links/rechts/runter, Hoch = drehen. Jede Reihe = 100 Punkte.</p>');
    var COLS = 10, ROWS = 20, SIZE = 20;
    var grid = [];
    for (var y = 0; y < ROWS; y++) { grid.push(new Array(COLS).fill(0)); }
    var shapes = [
      [[1, 1, 1, 1]], [[1, 1], [1, 1]], [[0, 1, 0], [1, 1, 1]],
      [[1, 0, 0], [1, 1, 1]], [[0, 0, 1], [1, 1, 1]],
      [[1, 1, 0], [0, 1, 1]], [[0, 1, 1], [1, 1, 0]]
    ];
    var cur = null, cx = 3, cy = 0, score = 0, lines = 0, over = false, timer = null;
    function newPiece() {
      cur = shapes[Math.floor(Math.random() * shapes.length)];
      cx = 3; cy = 0;
      if (collides(0, 0)) { over = true; clearInterval(timer); status.textContent = 'Game Over! Reihen: ' + lines + ' — Punktestand: ' + score; submitScore(score); }
    }
    function collides(dx, dy, shape) {
      shape = shape || cur;
      for (var y2 = 0; y2 < shape.length; y2++) {
        for (var x2 = 0; x2 < shape[y2].length; x2++) {
          if (!shape[y2][x2]) { continue; }
          var nx = cx + x2 + dx, ny = cy + y2 + dy;
          if (nx < 0 || nx >= COLS || ny >= ROWS || (ny >= 0 && grid[ny][nx])) { return true; }
        }
      }
      return false;
    }
    function rotate() {
      var r = cur[0].map(function (_, i) { return cur.map(function (row) { return row[i]; }).reverse(); });
      if (!collides(0, 0, r)) { cur = r; }
    }
    function lock() {
      cur.forEach(function (row, y2) {
        row.forEach(function (v, x2) {
          if (v && cy + y2 >= 0) { grid[cy + y2][cx + x2] = 1; }
        });
      });
      for (var y3 = ROWS - 1; y3 >= 0; y3--) {
        if (grid[y3].every(function (v) { return v; })) {
          grid.splice(y3, 1); grid.unshift(new Array(COLS).fill(0));
          lines++; score += 100; y3++;
        }
      }
      status.textContent = 'Reihen: ' + lines + ' — Punktestand: ' + score;
      submitScore(score);
      newPiece();
    }
    function draw() {
      ctx.fillStyle = '#111'; ctx.fillRect(0, 0, 200, 400);
      ctx.fillStyle = '#16a34a';
      grid.forEach(function (row, y2) { row.forEach(function (v, x2) { if (v) { ctx.fillRect(x2 * SIZE, y2 * SIZE, SIZE - 1, SIZE - 1); } }); });
      ctx.fillStyle = '#f59e0b';
      if (cur) {
        cur.forEach(function (row, y2) { row.forEach(function (v, x2) { if (v) { ctx.fillRect((cx + x2) * SIZE, (cy + y2) * SIZE, SIZE - 1, SIZE - 1); } }); });
      }
    }
    function step() {
      if (over) { return; }
      if (!collides(0, 1)) { cy++; } else { lock(); }
      draw();
    }
    document.addEventListener('keydown', function (e) {
      if (over || !cur) { return; }
      if (e.key === 'ArrowLeft' && !collides(-1, 0)) { cx--; }
      if (e.key === 'ArrowRight' && !collides(1, 0)) { cx++; }
      if (e.key === 'ArrowDown' && !collides(0, 1)) { cy++; }
      if (e.key === 'ArrowUp') { rotate(); }
      draw();
    });
    newPiece();
    timer = setInterval(step, 500);
    area.appendChild(status); area.appendChild(cv);
  }

  var inits = {
    tictactoe: initTicTacToe, snake: initSnake, memory: initMemory, game2048: init2048,
    minesweeper: initMinesweeper, flappy: initFlappy, rps: initRps, reaction: initReaction,
    mathrace: initMathRace, wordpuzzle: initWordPuzzle, towerdefense: initTowerDefense, tetris: initTetris
  };
  if (inits[game]) { inits[game](); }
})();
