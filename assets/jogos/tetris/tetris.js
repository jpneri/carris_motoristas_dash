/**
 * Tetris — Carris
 * Lógica convencional: 7-bag, rotação, lock delay, line clear, níveis.
 */
(function () {
    'use strict';

    var CONFIG = {
        cols: 10,
        rows: 22,
        deathLine: 2,
        totalLevels: 20,
        linesPerLevel: 10,
        lockDelayMs: 500,
        dropMsPerCell: 28,
        dropAnimMinMs: 90,
        dropAnimMaxMs: 420,
        tickBaseMs: 1000,
        tickMinMs: 100,
        tickStepMs: 50,
        spawnX: 3,
        spawnY: 0,
        storageHighScore: 'tetris_high_score',
        colors: {
            bg: '#000000',
            gridDot: 'rgb(40, 40, 40)',
            ghostAlpha: 0.35,
            yellow: 'rgb(255, 230, 0)',
            pink: 'rgb(255, 0, 150)',
            green: 'rgb(0, 230, 118)'
        },
        lineScores: [0, 100, 300, 500, 800]
    };

    var PIECE_COLORS = {
        I: 'pink',
        T: 'pink',
        Z: 'pink',
        O: 'green',
        S: 'green',
        J: 'yellow',
        L: 'yellow'
    };

    var PIECE_TYPES = ['I', 'O', 'T', 'S', 'Z', 'J', 'L'];

    /**
     * Forma base (estado 0) e tamanho da caixa de rotação de cada peça.
     * As restantes orientações são geradas por rotação, garantindo que
     * cada estado é sempre a mesma peça (nunca se transforma noutra).
     */
    var BASE_SHAPES = {
        I: { box: 4, cells: [[0, 1], [1, 1], [2, 1], [3, 1]] },
        O: { box: 2, cells: [[0, 0], [1, 0], [0, 1], [1, 1]] },
        T: { box: 3, cells: [[1, 0], [0, 1], [1, 1], [2, 1]] },
        S: { box: 3, cells: [[1, 0], [2, 0], [0, 1], [1, 1]] },
        Z: { box: 3, cells: [[0, 0], [1, 0], [1, 1], [2, 1]] },
        J: { box: 3, cells: [[0, 0], [0, 1], [1, 1], [2, 1]] },
        L: { box: 3, cells: [[2, 0], [0, 1], [1, 1], [2, 1]] }
    };

    /** Roda as células 90° no sentido horário dentro de uma caixa box×box. */
    function rotateCW(cells, box) {
        return cells.map(function (c) {
            return [box - 1 - c[1], c[0]];
        });
    }

    /**
     * Gera as orientações de uma peça a partir da forma base, descartando
     * estados de forma repetida (mantém I=2, O=1, T/S/Z/J/L=4).
     */
    function buildRotations(base) {
        var rotations = [];
        var seen = {};
        var current = base.cells;
        for (var i = 0; i < 4; i++) {
            var key = normalizePieceCells(current);
            if (seen[key] === undefined) {
                seen[key] = true;
                rotations.push(current);
            }
            current = rotateCW(current, base.box);
        }
        return rotations;
    }

    var PIECES = {};
    PIECE_TYPES.forEach(function (type) {
        PIECES[type] = { rotations: buildRotations(BASE_SHAPES[type]) };
    });

    function normalizePieceCells(cells) {
        var minX = cells[0][0];
        var minY = cells[0][1];
        for (var i = 1; i < cells.length; i++) {
            if (cells[i][0] < minX) minX = cells[i][0];
            if (cells[i][1] < minY) minY = cells[i][1];
        }
        return cells
            .map(function (c) { return [c[0] - minX, c[1] - minY]; })
            .sort(function (a, b) { return a[0] - b[0] || a[1] - b[1]; })
            .map(function (c) { return c[0] + ',' + c[1]; })
            .join('|');
    }

    function validatePieceRotations() {
        var errors = [];

        PIECE_TYPES.forEach(function (type) {
            var rots = PIECES[type].rotations;
            var base = BASE_SHAPES[type];
            var seen = {};

            // Formas que a peça base produz ao rodar 90° em 90°.
            var congruentShapes = {};
            var spin = base.cells;
            for (var s = 0; s < 4; s++) {
                congruentShapes[normalizePieceCells(spin)] = true;
                spin = rotateCW(spin, base.box);
            }

            for (var i = 0; i < rots.length; i++) {
                var key = normalizePieceCells(rots[i]);
                if (seen[key] !== undefined) {
                    errors.push(type + ': rotações ' + seen[key] + ' e ' + i + ' repetem a mesma forma');
                }
                if (!congruentShapes[key]) {
                    errors.push(type + ': rotação ' + i + ' não corresponde à mesma peça');
                }
                seen[key] = i;
            }
        });

        if (errors.length) {
            console.error('[Tetris] Definições de peças inválidas:', errors);
        }
    }

    var canvas = document.getElementById('tetris-canvas');
    if (!canvas) return;

    var ctx = canvas.getContext('2d');
    var previewCanvases = [
        document.getElementById('tetris-next-0'),
        document.getElementById('tetris-next-1')
    ];

    var elLines = document.getElementById('tetris-lines');
    var elLevel = document.getElementById('tetris-level');
    var elScore = document.getElementById('tetris-score');
    var elBadge = document.getElementById('tetris-badge');
    var elHighScore = document.getElementById('tetris-highscore-value');
    var overlay = document.getElementById('tetris-overlay');
    var overlayTitle = document.getElementById('tetris-overlay-title');
    var overlaySub = document.getElementById('tetris-overlay-sub');
    var canvasWrap = document.getElementById('tetris-canvas-wrap');

    var cellSize = 0;
    var offsetX = 0;
    var offsetY = 0;
    var gravityTimer = null;
    var lockTimer = null;
    var dropAnimFrame = null;

    var state = {
        board: [],
        active: null,
        queue: [],
        bag: [],
        score: 0,
        lines: 0,
        level: 1,
        lastLineBonus: 0,
        tickMs: CONFIG.tickBaseMs,
        paused: false,
        gameOver: false,
        started: false,
        demoMode: true,
        locking: false,
        committing: false,
        dropping: false,
        dropAnim: null
    };

    function colorForType(type) {
        var key = PIECE_COLORS[type];
        return CONFIG.colors[key] || CONFIG.colors.yellow;
    }

    function createEmptyBoard() {
        var b = [];
        for (var c = 0; c < CONFIG.cols; c++) {
            b[c] = [];
            for (var r = 0; r < CONFIG.rows; r++) {
                b[c][r] = 0;
            }
        }
        return b;
    }

    function shuffle(arr) {
        var a = arr.slice();
        for (var i = a.length - 1; i > 0; i--) {
            var j = Math.floor(Math.random() * (i + 1));
            var t = a[i];
            a[i] = a[j];
            a[j] = t;
        }
        return a;
    }

    function refillBag() {
        state.bag = shuffle(PIECE_TYPES);
    }

    function pullFromBag() {
        if (state.bag.length === 0) refillBag();
        return state.bag.shift();
    }

    function ensureQueue() {
        while (state.queue.length < 5) {
            state.queue.push(pullFromBag());
        }
    }

    function getRotationCount(type) {
        return PIECES[type].rotations.length;
    }

    function getCells(type, rot, px, py) {
        var shape = PIECES[type].rotations[rot % getRotationCount(type)];
        return shape.map(function (cell) {
            return { x: px + cell[0], y: py + cell[1] };
        });
    }

    function isValid(type, rot, px, py, ignoreActive) {
        var cells = getCells(type, rot, px, py);
        for (var i = 0; i < cells.length; i++) {
            var c = cells[i];
            if (c.x < 0 || c.x >= CONFIG.cols || c.y >= CONFIG.rows) return false;
            if (c.y >= 0 && state.board[c.x][c.y]) return false;
        }
        return true;
    }

    function tickForLevel(level) {
        var reduction = (level - 1) * CONFIG.tickStepMs;
        return Math.max(CONFIG.tickMinMs, CONFIG.tickBaseMs - reduction);
    }

    function formatLevel(n) {
        return String(n).padStart(2, '0') + '/' + String(CONFIG.totalLevels).padStart(2, '0');
    }

    function formatScore(n) {
        return n.toLocaleString('pt-PT').replace(/\u00A0/g, ' ');
    }

    function loadHighScore() {
        try {
            var v = localStorage.getItem(CONFIG.storageHighScore);
            return v ? parseInt(v, 10) : 0;
        } catch (e) {
            return 0;
        }
    }

    function saveHighScore() {
        try {
            var cur = loadHighScore();
            if (state.score > cur) {
                localStorage.setItem(CONFIG.storageHighScore, String(state.score));
            }
        } catch (e) { /* ignore */ }
    }

    function updateUI() {
        if (elLines) elLines.textContent = String(state.lines);
        if (elLevel) {
            elLevel.textContent = state.demoMode
                ? '00/' + String(CONFIG.totalLevels).padStart(2, '0')
                : formatLevel(Math.min(state.level, CONFIG.totalLevels));
        }
        if (elScore) elScore.textContent = formatScore(state.score);
        if (elBadge) elBadge.textContent = '+' + state.lastLineBonus;
        if (elHighScore) elHighScore.textContent = formatScore(loadHighScore());
    }

    function buildDemoBoard() {
        var b = createEmptyBoard();
        var base = CONFIG.rows - 6;
        var pattern = [
            ['J', 0, 3, base],
            ['O', 0, 5, base],
            ['T', 0, 7, base],
            ['S', 0, 2, base + 1],
            ['I', 0, 4, base + 1],
            ['Z', 0, 6, base + 1],
            ['L', 0, 1, base + 2],
            ['T', 0, 5, base + 2],
            ['O', 0, 7, base + 2]
        ];
        pattern.forEach(function (p) {
            var cells = getCells(p[0], p[1], p[2], p[3]);
            cells.forEach(function (c) {
                if (c.y >= 0 && c.y < CONFIG.rows && c.x >= 0 && c.x < CONFIG.cols) {
                    b[c.x][c.y] = colorForType(p[0]);
                }
            });
        });
        return b;
    }

    function initDemo() {
        state.board = buildDemoBoard();
        state.active = { type: 'L', rot: 0, x: 3, y: 2 };
        state.queue = ['I', 'T'];
        state.bag = [];
        refillBag();
        state.score = 0;
        state.lines = 0;
        state.level = 1;
        state.lastLineBonus = 0;
        state.tickMs = CONFIG.tickBaseMs;
        state.paused = false;
        state.gameOver = false;
        state.started = false;
        state.demoMode = true;
        state.locking = false;
        state.committing = false;
        state.dropping = false;
        state.dropAnim = null;
        cancelDropAnim();
        updateUI();
        drawPreviews();
        showOverlay('Pronto para jogar', 'Toque ou deslize no ecrã para iniciar', startGame);
    }

    function resetGame() {
        state.board = createEmptyBoard();
        state.queue = [];
        state.bag = [];
        refillBag();
        ensureQueue();
        state.score = 0;
        state.lines = 0;
        state.level = 1;
        state.lastLineBonus = 0;
        state.tickMs = tickForLevel(1);
        state.paused = false;
        state.gameOver = false;
        state.started = true;
        state.demoMode = false;
        state.locking = false;
        state.committing = false;
        state.dropping = false;
        state.dropAnim = null;
        cancelLockTimer();
        cancelDropAnim();
        spawnPiece();
        updateUI();
        drawPreviews();
    }

    function startGame() {
        hideOverlay();
        stopGravity();
        resetGame();
        startGravity();
        resizeCanvas();
        draw();
    }

    function restartGame() {
        hideOverlay();
        stopGravity();
        cancelLockTimer();
        cancelDropAnim();
        resetGame();
        startGravity();
        resizeCanvas();
        draw();
    }

    function spawnPiece() {
        ensureQueue();
        var type = state.queue.shift();
        ensureQueue();
        var spawnX = type === 'O' ? 4 : CONFIG.spawnX;
        state.active = { type: type, rot: 0, x: spawnX, y: CONFIG.spawnY };

        if (!isValid(type, 0, spawnX, CONFIG.spawnY)) {
            endGame();
            return false;
        }
        state.locking = false;
        cancelLockTimer();
        drawPreviews();
        return true;
    }

    function cancelLockTimer() {
        if (lockTimer) {
            clearTimeout(lockTimer);
            lockTimer = null;
        }
    }

    function cancelDropAnim() {
        if (dropAnimFrame) {
            cancelAnimationFrame(dropAnimFrame);
            dropAnimFrame = null;
        }
        state.dropping = false;
        state.dropAnim = null;
    }

    function easeOutQuad(t) {
        return 1 - (1 - t) * (1 - t);
    }

    function resetLockTimer() {
        cancelLockTimer();
        if (!state.active || state.paused || state.gameOver || !state.started) return;
        state.locking = true;
        lockTimer = setTimeout(lockPiece, CONFIG.lockDelayMs);
    }

    function isRowFull(row) {
        for (var c = 0; c < CONFIG.cols; c++) {
            if (!state.board[c][row]) return false;
        }
        return true;
    }

    function clearLines() {
        var keptRows = [];
        var cleared = 0;

        for (var r = 0; r < CONFIG.rows; r++) {
            if (isRowFull(r)) {
                cleared++;
            } else {
                keptRows.push(r);
            }
        }

        if (cleared === 0) return 0;

        var nextBoard = createEmptyBoard();
        var writeRow = CONFIG.rows - 1;
        for (var i = keptRows.length - 1; i >= 0; i--) {
            var srcRow = keptRows[i];
            for (var c = 0; c < CONFIG.cols; c++) {
                nextBoard[c][writeRow] = state.board[c][srcRow];
            }
            writeRow--;
        }

        state.board = nextBoard;
        return cleared;
    }

    function applyLineClearScore(cleared) {
        if (cleared <= 0) return;
        var bonus = CONFIG.lineScores[cleared] * state.level;
        state.score += bonus;
        state.lastLineBonus = bonus;
        state.lines += cleared;
        var newLevel = Math.min(
            CONFIG.totalLevels,
            Math.floor(state.lines / CONFIG.linesPerLevel) + 1
        );
        if (newLevel !== state.level) {
            state.level = newLevel;
            state.tickMs = tickForLevel(newLevel);
            restartGravity();
        }
        saveHighScore();
    }

    function lockPiece() {
        if (state.committing || !state.active) return;

        if (isValid(state.active.type, state.active.rot, state.active.x, state.active.y + 1)) {
            syncLockAfterAction();
            return;
        }

        state.committing = true;
        cancelLockTimer();
        state.locking = false;

        var type = state.active.type;
        var cells = getCells(type, state.active.rot, state.active.x, state.active.y);
        var color = colorForType(type);

        for (var i = 0; i < cells.length; i++) {
            var c = cells[i];
            if (c.y >= 0 && c.y < CONFIG.rows && c.x >= 0 && c.x < CONFIG.cols) {
                state.board[c.x][c.y] = color;
            }
        }

        state.active = null;

        var cleared = clearLines();
        applyLineClearScore(cleared);

        if (checkDeathLine()) {
            state.committing = false;
            endGame();
            return;
        }

        updateUI();
        if (!spawnPiece()) {
            state.committing = false;
            endGame();
            return;
        }

        state.committing = false;
        draw();
    }

    function checkDeathLine() {
        for (var c = 0; c < CONFIG.cols; c++) {
            for (var r = 0; r < CONFIG.deathLine; r++) {
                if (state.board[c][r]) return true;
            }
        }
        return false;
    }

    function tryMove(dx, dy, userSoftDrop) {
        if (!state.active || state.paused || state.gameOver || state.dropping) return false;
        var a = state.active;
        if (isValid(a.type, a.rot, a.x + dx, a.y + dy)) {
            a.x += dx;
            a.y += dy;
            if (userSoftDrop && dy > 0) state.score += 1;
            syncLockAfterAction();
            draw();
            return true;
        }
        return false;
    }

    function normalizeRot(type, rot) {
        var count = getRotationCount(type);
        return ((rot % count) + count) % count;
    }

    function isOnGround() {
        if (!state.active) return false;
        var a = state.active;
        return !isValid(a.type, a.rot, a.x, a.y + 1);
    }

    function tryRotate(dir) {
        if (!state.active || state.paused || state.gameOver || state.dropping) return false;
        var a = state.active;
        var count = getRotationCount(a.type);

        if (count <= 1) {
            var kicksOnly = [0, -1, 1];
            for (var k = 0; k < kicksOnly.length; k++) {
                if (isValid(a.type, 0, a.x + kicksOnly[k], a.y)) {
                    a.x += kicksOnly[k];
                    syncLockAfterAction();
                    draw();
                    return true;
                }
            }
            return false;
        }

        var newRot = normalizeRot(a.type, a.rot + dir);
        var kickTests = [
            [0, 0], [-1, 0], [1, 0], [-2, 0], [2, 0],
            [0, -1], [0, 1], [-1, -1], [1, -1], [-1, 1], [1, 1]
        ];
        for (var i = 0; i < kickTests.length; i++) {
            var dx = kickTests[i][0];
            var dy = kickTests[i][1];
            if (isValid(a.type, newRot, a.x + dx, a.y + dy)) {
                a.rot = newRot;
                a.x += dx;
                a.y += dy;
                syncLockAfterAction();
                draw();
                return true;
            }
        }
        return false;
    }

    /** Reinicia lock delay no chão; cancela se a peça deixou de estar apoiada. */
    function syncLockAfterAction() {
        if (isOnGround()) {
            resetLockTimer();
        } else {
            state.locking = false;
            cancelLockTimer();
        }
    }

    function hardDrop() {
        if (!state.active || state.paused || state.gameOver || state.committing || state.dropping) return;

        var a = state.active;
        var targetY = getGhostY();
        var distance = targetY - a.y;

        cancelLockTimer();
        state.locking = false;

        if (distance <= 0) {
            lockPiece();
            return;
        }

        var startY = a.y;
        var startTime = performance.now();
        var duration = Math.min(
            CONFIG.dropAnimMaxMs,
            Math.max(CONFIG.dropAnimMinMs, distance * CONFIG.dropMsPerCell)
        );

        state.dropping = true;
        state.dropAnim = {
            startY: startY,
            targetY: targetY,
            startTime: startTime,
            duration: duration,
            visualY: startY
        };

        function dropTick(now) {
            if (!state.active || !state.dropAnim) {
                cancelDropAnim();
                return;
            }

            var anim = state.dropAnim;
            var elapsed = now - anim.startTime;
            var t = Math.min(1, elapsed / anim.duration);
            anim.visualY = anim.startY + (anim.targetY - anim.startY) * easeOutQuad(t);
            draw();

            if (t < 1) {
                dropAnimFrame = requestAnimationFrame(dropTick);
                return;
            }

            a.y = anim.targetY;
            state.score += distance * 2;
            cancelDropAnim();
            updateUI();
            lockPiece();
        }

        dropAnimFrame = requestAnimationFrame(dropTick);
    }

    function gravityStep() {
        if (state.paused || state.gameOver || !state.started || state.demoMode || !state.active || state.committing || state.dropping) return;
        if (tryMove(0, 1, false)) {
            state.locking = false;
            cancelLockTimer();
        } else if (!lockTimer) {
            resetLockTimer();
        }
    }

    function getGhostY() {
        if (!state.active) return 0;
        var a = state.active;
        var gy = a.y;
        while (isValid(a.type, a.rot, a.x, gy + 1)) {
            gy++;
        }
        return gy;
    }

    function endGame() {
        state.gameOver = true;
        state.started = false;
        state.committing = false;
        cancelDropAnim();
        stopGravity();
        cancelLockTimer();
        saveHighScore();
        state.lastLineBonus = 0;
        updateUI();
        draw();
        showOverlay('Fim de jogo', 'Pontos: ' + formatScore(state.score) + ' · Toque para jogar novamente', restartGame);
    }

    function showOverlay(title, sub, action) {
        if (!overlay) return;
        overlayTitle.textContent = title;
        overlaySub.textContent = sub;
        overlay._action = action;
        overlay.classList.add('is-visible');
    }

    function hideOverlay() {
        if (overlay) overlay.classList.remove('is-visible');
    }

    function togglePause() {
        if (state.demoMode || state.gameOver || !state.started || state.dropping) return;
        state.paused = !state.paused;
        updateUI();
        if (state.paused) {
            stopGravity();
            cancelLockTimer();
            showOverlay('Pausado', 'Toque no ecrã para retomar', function () {
                state.paused = false;
                hideOverlay();
                updateUI();
                if (state.locking) resetLockTimer();
                startGravity();
                draw();
            });
        } else {
            hideOverlay();
            if (state.locking) resetLockTimer();
            startGravity();
        }
    }

    function startGravity() {
        stopGravity();
        gravityTimer = setInterval(gravityStep, state.tickMs);
    }

    function stopGravity() {
        if (gravityTimer) {
            clearInterval(gravityTimer);
            gravityTimer = null;
        }
    }

    function restartGravity() {
        if (state.started && !state.paused && !state.gameOver) {
            startGravity();
        }
    }

    function resizeCanvas() {
        var wrap = canvas.parentElement;
        if (!wrap) return false;
        var rect = wrap.getBoundingClientRect();
        var w = Math.floor(rect.width);
        var h = Math.floor(rect.height);
        var minSize = (window.JogosMobile && window.JogosMobile.MIN_CANVAS_SIZE) || 48;
        if (w < minSize || h < minSize) return false;
        var dpr = window.devicePixelRatio || 1;
        canvas.width = w * dpr;
        canvas.height = h * dpr;
        canvas.style.width = w + 'px';
        canvas.style.height = h + 'px';
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        var cellW = w / CONFIG.cols;
        var cellH = h / CONFIG.rows;
        cellSize = Math.min(cellW, cellH);
        var gridW = cellSize * CONFIG.cols;
        var gridH = cellSize * CONFIG.rows;
        offsetX = (w - gridW) / 2;
        offsetY = (h - gridH) / 2;
        return true;
    }

    function refreshLayout() {
        if (!resizeCanvas()) return;
        draw();
        drawPreviews();
        if (window.JogosMobile) window.JogosMobile.lockScroll();
    }

    function cellCenter(x, y) {
        return {
            cx: offsetX + x * cellSize + cellSize / 2,
            cy: offsetY + y * cellSize + cellSize / 2
        };
    }

    function drawRoundedRect(cx, cy, size, radius, fill, alpha) {
        var half = size / 2;
        var x = cx - half;
        var y = cy - half;
        var r = Math.min(radius, half);
        ctx.save();
        if (alpha !== undefined) ctx.globalAlpha = alpha;
        ctx.fillStyle = fill;
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.lineTo(x + size - r, y);
        ctx.quadraticCurveTo(x + size, y, x + size, y + r);
        ctx.lineTo(x + size, y + size - r);
        ctx.quadraticCurveTo(x + size, y + size, x + size - r, y + size);
        ctx.lineTo(x + r, y + size);
        ctx.quadraticCurveTo(x, y + size, x, y + size - r);
        ctx.lineTo(x, y + r);
        ctx.quadraticCurveTo(x, y, x + r, y);
        ctx.closePath();
        ctx.fill();
        ctx.restore();
    }

    function drawBlockAt(col, row, fill, alpha) {
        var p = cellCenter(col, row);
        var size = cellSize * 0.82;
        drawRoundedRect(p.cx, p.cy, size, size * 0.35, fill, alpha);
    }

    function drawGrid() {
        var w = canvas.clientWidth;
        var h = canvas.clientHeight;
        ctx.fillStyle = CONFIG.colors.bg;
        ctx.fillRect(0, 0, w, h);
        var dotR = Math.max(1, cellSize * 0.08);
        ctx.fillStyle = CONFIG.colors.gridDot;
        for (var row = 0; row < CONFIG.rows; row++) {
            for (var col = 0; col < CONFIG.cols; col++) {
                var p = cellCenter(col, row);
                ctx.beginPath();
                ctx.arc(p.cx, p.cy, dotR, 0, Math.PI * 2);
                ctx.fill();
            }
        }
    }

    function drawBoard() {
        for (var c = 0; c < CONFIG.cols; c++) {
            for (var r = 0; r < CONFIG.rows; r++) {
                if (state.board[c][r]) {
                    drawBlockAt(c, r, state.board[c][r]);
                }
            }
        }
    }

    function drawActivePiece(alpha) {
        if (!state.active) return;
        var a = state.active;
        var drawY = state.dropAnim ? state.dropAnim.visualY : a.y;
        var cells = getCells(a.type, a.rot, a.x, drawY);
        var fill = colorForType(a.type);
        cells.forEach(function (cell) {
            if (cell.y >= 0) drawBlockAt(cell.x, cell.y, fill, alpha);
        });
    }

    function drawGhost() {
        if (!state.active || state.demoMode || state.dropping) return;
        var gy = getGhostY();
        if (gy === state.active.y) return;
        var a = state.active;
        var cells = getCells(a.type, a.rot, a.x, gy);
        var fill = colorForType(a.type);
        cells.forEach(function (cell) {
            if (cell.y >= 0) drawBlockAt(cell.x, cell.y, fill, CONFIG.colors.ghostAlpha);
        });
    }

    function draw() {
        drawGrid();
        drawBoard();
        drawGhost();
        drawActivePiece();
    }

    function drawPreviewOn(canvasEl, type) {
        if (!canvasEl || !type) return;
        var pctx = canvasEl.getContext('2d');
        var w = canvasEl.clientWidth || 48;
        var h = canvasEl.clientHeight || 48;
        var dpr = window.devicePixelRatio || 1;
        canvasEl.width = w * dpr;
        canvasEl.height = h * dpr;
        pctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        pctx.fillStyle = '#000';
        pctx.fillRect(0, 0, w, h);

        var shape = PIECES[type].rotations[0];
        var minX = 4, maxX = 0, minY = 4, maxY = 0;
        shape.forEach(function (c) {
            minX = Math.min(minX, c[0]);
            maxX = Math.max(maxX, c[0]);
            minY = Math.min(minY, c[1]);
            maxY = Math.max(maxY, c[1]);
        });
        var pw = maxX - minX + 1;
        var ph = maxY - minY + 1;
        var cs = Math.min((w - 8) / pw, (h - 8) / ph);
        var ox = (w - pw * cs) / 2 - minX * cs;
        var oy = (h - ph * cs) / 2 - minY * cs;
        var fill = colorForType(type);
        var size = cs * 0.82;
        var rad = size * 0.35;

        shape.forEach(function (c) {
            var cx = ox + c[0] * cs + cs / 2;
            var cy = oy + c[1] * cs + cs / 2;
            var half = size / 2;
            var x = cx - half;
            var y = cy - half;
            var r = Math.min(rad, half);
            pctx.fillStyle = fill;
            pctx.beginPath();
            pctx.moveTo(x + r, y);
            pctx.lineTo(x + size - r, y);
            pctx.quadraticCurveTo(x + size, y, x + size, y + r);
            pctx.lineTo(x + size, y + size - r);
            pctx.quadraticCurveTo(x + size, y + size, x + size - r, y + size);
            pctx.lineTo(x + r, y + size);
            pctx.quadraticCurveTo(x, y + size, x, y + size - r);
            pctx.lineTo(x, y + r);
            pctx.quadraticCurveTo(x, y, x + r, y);
            pctx.closePath();
            pctx.fill();
        });
    }

    function drawPreviews() {
        for (var i = 0; i < previewCanvases.length; i++) {
            var type = state.queue[i] || null;
            drawPreviewOn(previewCanvases[i], type);
        }
    }

    var ROTATE_KEYS = ['ArrowUp', 'x', 'X', 'z', 'Z'];

    function onKeyDown(e) {
        if (e.repeat && ROTATE_KEYS.indexOf(e.key) >= 0) {
            e.preventDefault();
            return;
        }

        if (state.demoMode && !state.started) {
            if (['ArrowLeft', 'ArrowRight', 'ArrowDown', 'ArrowUp', ' ', 'x', 'X', 'z', 'Z'].indexOf(e.key) >= 0) {
                startGame();
            }
        }
        if (!state.started && state.demoMode) return;

        switch (e.key) {
            case 'ArrowLeft':
                e.preventDefault();
                tryMove(-1, 0, false);
                break;
            case 'ArrowRight':
                e.preventDefault();
                tryMove(1, 0, false);
                break;
            case 'ArrowDown':
                e.preventDefault();
                hardDrop();
                break;
            case 'ArrowUp':
            case 'x':
            case 'X':
                e.preventDefault();
                tryRotate(1);
                break;
            case 'z':
            case 'Z':
                e.preventDefault();
                tryRotate(-1);
                break;
            case ' ':
                e.preventDefault();
                hardDrop();
                break;
            case 'p':
            case 'P':
                e.preventDefault();
                togglePause();
                break;
            case 'r':
            case 'R':
                e.preventDefault();
                if (state.gameOver || state.started) restartGame();
                break;
        }
    }

    var touchStartX = 0;
    var touchStartY = 0;

    function onTouchStart(e) {
        if (e.touches.length !== 1) return;
        touchStartX = e.touches[0].clientX;
        touchStartY = e.touches[0].clientY;
    }

    function handleOverlayTap(e) {
        if (!overlay || !overlay.classList.contains('is-visible') || !overlay._action) return;
        if (e && e.preventDefault) e.preventDefault();
        overlay._action();
    }

    function onTouchEnd(e) {
        if (e.changedTouches.length !== 1) return;
        var dx = e.changedTouches[0].clientX - touchStartX;
        var dy = e.changedTouches[0].clientY - touchStartY;
        var th = 28;
        if (Math.abs(dx) < th && Math.abs(dy) < th) {
            handleOverlayTap(e);
            return;
        }
        if (state.demoMode && !state.started) {
            startGame();
            return;
        }
        if (!state.started || state.paused || state.gameOver) return;
        if (Math.abs(dx) > Math.abs(dy)) {
            tryMove(dx > 0 ? 1 : -1, 0, false);
        } else if (dy > 0) {
            hardDrop();
        } else {
            tryRotate(1);
        }
    }

    document.addEventListener('keydown', onKeyDown);
    canvas.addEventListener('touchstart', onTouchStart, { passive: true });
    canvas.addEventListener('touchend', onTouchEnd, { passive: false });
    canvas.addEventListener('touchmove', function (e) {
        e.preventDefault();
    }, { passive: false });

    if (canvasWrap) {
        canvasWrap.addEventListener('click', function (e) {
            if (overlay && overlay.classList.contains('is-visible')) {
                handleOverlayTap(e);
            }
        });
    }

    if (window.JogosMobile) {
        window.JogosMobile.installViewportRefresh(refreshLayout);
    } else {
        window.addEventListener('resize', refreshLayout);
    }

    validatePieceRotations();
    initDemo();
    refreshLayout();
    updateUI();
})();
