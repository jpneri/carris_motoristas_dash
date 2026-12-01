/**
 * Jogo da Cobrinha — Carris
 * Canvas + grade discreta, controles teclado/swipe, pausa e localStorage.
 */
(function () {
    'use strict';

    var CONFIG = {
        cols: 18,
        rows: 28,
        pointsPerPellet: 100,
        pointsPerLevel: 500,
        totalLevels: 20,
        tickBaseMs: 180,
        tickMinMs: 80,
        tickStepMs: 8,
        bonusPerPellet: 1,
        storageHighScore: 'cobra_high_score',
        storageLastLevel: 'cobra_last_level',
        colors: {
            bg: '#000000',
            gridDot: 'rgb(40, 40, 40)',
            snake: 'rgb(255, 230, 0)',
            pellet: 'rgb(255, 0, 150)',
            eye: '#ffffff'
        }
    };

    var DIRECTION = {
        UP: { x: 0, y: -1, key: 'UP' },
        DOWN: { x: 0, y: 1, key: 'DOWN' },
        LEFT: { x: -1, y: 0, key: 'LEFT' },
        RIGHT: { x: 1, y: 0, key: 'RIGHT' }
    };

    var OPOSITE = {
        UP: 'DOWN',
        DOWN: 'UP',
        LEFT: 'RIGHT',
        RIGHT: 'LEFT'
    };

    var canvas = document.getElementById('cobra-canvas');
    if (!canvas) return;

    var ctx = canvas.getContext('2d');
    var elLevel = document.getElementById('cobra-level');
    var elPoints = document.getElementById('cobra-points');
    var elBadge = document.getElementById('cobra-badge');
    var elHighScore = document.getElementById('cobra-highscore-value');
    var overlay = document.getElementById('cobra-overlay');
    var overlayTitle = document.getElementById('cobra-overlay-title');
    var overlaySub = document.getElementById('cobra-overlay-sub');
    var canvasWrap = document.getElementById('cobra-canvas-wrap');
    var btnPause = document.getElementById('cobra-btn-pause');
    var btnRestart = document.getElementById('cobra-btn-restart');

    var cellSize = 0;
    var offsetX = 0;
    var offsetY = 0;
    var timerId = null;

    var state = {
        snake: [],
        direction: DIRECTION.RIGHT,
        nextDirection: DIRECTION.RIGHT,
        pellet: { x: 0, y: 0 },
        score: 0,
        bonusStreak: 0,
        level: 0,
        tickMs: CONFIG.tickBaseMs,
        paused: false,
        gameOver: false,
        started: false,
        demoMode: true
    };

    function getDemoSnake() {
        return [
            { x: 7, y: 10 },
            { x: 8, y: 10 },
            { x: 9, y: 10 },
            { x: 9, y: 11 },
            { x: 9, y: 12 }
        ];
    }

    function getDemoPellet() {
        return { x: 6, y: 10 };
    }

    function initDemoState() {
        state.snake = getDemoSnake();
        state.direction = DIRECTION.DOWN;
        state.nextDirection = DIRECTION.DOWN;
        state.pellet = getDemoPellet();
        state.score = 0;
        state.bonusStreak = 0;
        state.level = 0;
        state.tickMs = CONFIG.tickBaseMs;
        state.paused = false;
        state.gameOver = false;
        state.started = false;
        state.demoMode = true;
        updateUI();
        showOverlay('Pronto para jogar', 'Toque ou deslize no ecrã para iniciar', startGame);
    }

    function getCenterSnake() {
        var cx = Math.floor(CONFIG.cols / 2);
        var cy = Math.floor(CONFIG.rows / 2);
        return [
            { x: cx, y: cy },
            { x: cx - 1, y: cy },
            { x: cx - 2, y: cy }
        ];
    }

    function resetPlayingState() {
        state.snake = getCenterSnake();
        state.direction = DIRECTION.RIGHT;
        state.nextDirection = DIRECTION.RIGHT;
        state.score = 0;
        state.bonusStreak = 0;
        state.level = 1;
        state.tickMs = tickForLevel(1);
        state.paused = false;
        state.gameOver = false;
        state.started = true;
        state.demoMode = false;
        spawnPellet();
        updateUI();
    }

    function startGame() {
        hideOverlay();
        resetPlayingState();
        startLoop();
        draw();
    }

    function restartGame() {
        stopLoop();
        hideOverlay();
        resetPlayingState();
        startLoop();
        draw();
    }

    function tickForLevel(level) {
        var reduction = (level - 1) * CONFIG.tickStepMs;
        return Math.max(CONFIG.tickMinMs, CONFIG.tickBaseMs - reduction);
    }

    function computeLevel() {
        if (!state.started || state.demoMode) return 0;
        var lvl = Math.floor(state.score / CONFIG.pointsPerLevel) + 1;
        return Math.min(lvl, CONFIG.totalLevels);
    }

    function formatLevel(n, total) {
        var a = String(n).padStart(2, '0');
        var b = String(total).padStart(2, '0');
        return a + '/' + b;
    }

    function formatPoints(n) {
        return n.toLocaleString('pt-PT').replace(/\u00A0/g, ' ') + ' Pts';
    }

    function formatBadge(streak) {
        return '+' + streak;
    }

    function loadHighScore() {
        try {
            var v = localStorage.getItem(CONFIG.storageHighScore);
            return v ? parseInt(v, 10) : 0;
        } catch (e) {
            return 0;
        }
    }

    function saveHighScore(score) {
        try {
            var current = loadHighScore();
            if (score > current) {
                localStorage.setItem(CONFIG.storageHighScore, String(score));
            }
            var lvl = computeLevel();
            if (lvl > 0) {
                localStorage.setItem(CONFIG.storageLastLevel, String(lvl));
            }
        } catch (e) { /* ignore */ }
    }

    function updateUI() {
        var lvl = state.demoMode ? 0 : computeLevel();
        if (elLevel) {
            elLevel.textContent = formatLevel(lvl, CONFIG.totalLevels);
        }
        if (elPoints) {
            elPoints.textContent = formatPoints(state.score);
        }
        if (elBadge) {
            elBadge.textContent = formatBadge(state.bonusStreak);
        }
        if (elHighScore) {
            elHighScore.textContent = formatPoints(loadHighScore()).replace(' Pts', '');
        }
        if (btnPause) {
            btnPause.textContent = state.paused ? 'Retomar' : 'Pausar';
            btnPause.disabled = state.demoMode || state.gameOver;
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
        if (window.JogosMobile) window.JogosMobile.lockScroll();
    }

    function cellCenter(x, y) {
        return {
            cx: offsetX + x * cellSize + cellSize / 2,
            cy: offsetY + y * cellSize + cellSize / 2
        };
    }

    function drawGrid() {
        var w = canvas.clientWidth;
        var h = canvas.clientHeight;
        ctx.fillStyle = CONFIG.colors.bg;
        ctx.fillRect(0, 0, w, h);

        var r = Math.max(1.2, cellSize * 0.08);
        ctx.fillStyle = CONFIG.colors.gridDot;

        for (var row = 0; row < CONFIG.rows; row++) {
            for (var col = 0; col < CONFIG.cols; col++) {
                var p = cellCenter(col, row);
                ctx.beginPath();
                ctx.arc(p.cx, p.cy, r, 0, Math.PI * 2);
                ctx.fill();
            }
        }
    }

    function drawRoundedRect(cx, cy, size, radius, fill) {
        var half = size / 2;
        var x = cx - half;
        var y = cy - half;
        var r = Math.min(radius, half);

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
    }

    function drawEyes(cx, cy, dir) {
        var eyeR = Math.max(1.5, cellSize * 0.1);
        var off = cellSize * 0.18;
        var e1, e2;

        if (dir.key === 'UP') {
            e1 = { x: cx - off, y: cy - off };
            e2 = { x: cx + off, y: cy - off };
        } else if (dir.key === 'DOWN') {
            e1 = { x: cx - off, y: cy + off };
            e2 = { x: cx + off, y: cy + off };
        } else if (dir.key === 'LEFT') {
            e1 = { x: cx - off, y: cy - off };
            e2 = { x: cx - off, y: cy + off };
        } else {
            e1 = { x: cx + off, y: cy - off };
            e2 = { x: cx + off, y: cy + off };
        }

        ctx.fillStyle = CONFIG.colors.eye;
        ctx.beginPath();
        ctx.arc(e1.x, e1.y, eyeR, 0, Math.PI * 2);
        ctx.arc(e2.x, e2.y, eyeR, 0, Math.PI * 2);
        ctx.fill();
    }

    function drawSnake() {
        var segSize = Math.max(4, cellSize * 0.82);
        var radius = segSize * 0.35;

        for (var i = state.snake.length - 1; i >= 0; i--) {
            var seg = state.snake[i];
            var p = cellCenter(seg.x, seg.y);
            drawRoundedRect(p.cx, p.cy, segSize, radius, CONFIG.colors.snake);
            if (i === 0) {
                drawEyes(p.cx, p.cy, state.direction);
            }
        }
    }

    function drawPellet() {
        var p = cellCenter(state.pellet.x, state.pellet.y);
        var r = Math.max(2, cellSize * 0.32);
        ctx.fillStyle = CONFIG.colors.pellet;
        ctx.beginPath();
        ctx.arc(p.cx, p.cy, r, 0, Math.PI * 2);
        ctx.fill();
    }

    function draw() {
        drawGrid();
        drawPellet();
        drawSnake();
    }

    function isOccupied(x, y, skipTail) {
        var limit = skipTail ? state.snake.length - 1 : state.snake.length;
        for (var i = 0; i < limit; i++) {
            if (state.snake[i].x === x && state.snake[i].y === y) return true;
        }
        return false;
    }

    function spawnPellet() {
        var attempts = 0;
        var max = CONFIG.cols * CONFIG.rows;
        do {
            var x = Math.floor(Math.random() * CONFIG.cols);
            var y = Math.floor(Math.random() * CONFIG.rows);
            if (!isOccupied(x, y, false)) {
                state.pellet = { x: x, y: y };
                return;
            }
            attempts++;
        } while (attempts < max);
    }

    function setDirection(dir) {
        if (OPOSITE[state.direction.key] === dir.key) return;
        state.nextDirection = dir;
        if (!state.started && state.demoMode) {
            startGame();
            state.nextDirection = dir;
            state.direction = dir;
        }
    }

    /** Atravessa a borda e surge do lado oposto (grade toroidal). */
    function wrapCell(value, size) {
        return ((value % size) + size) % size;
    }

    function tick() {
        if (state.paused || state.gameOver || !state.started || state.demoMode) return;

        state.direction = state.nextDirection;

        var head = state.snake[0];
        var nx = wrapCell(head.x + state.direction.x, CONFIG.cols);
        var ny = wrapCell(head.y + state.direction.y, CONFIG.rows);

        var ate = nx === state.pellet.x && ny === state.pellet.y;
        var newHead = { x: nx, y: ny };

        for (var i = 0; i < state.snake.length; i++) {
            var checkTail = !ate && i === state.snake.length - 1;
            if (checkTail) continue;
            if (state.snake[i].x === nx && state.snake[i].y === ny) {
                endGame();
                return;
            }
        }

        state.snake.unshift(newHead);

        if (ate) {
            state.score += CONFIG.pointsPerPellet;
            state.bonusStreak += CONFIG.bonusPerPellet;
            var newLevel = computeLevel();
            if (newLevel !== state.level) {
                state.level = newLevel;
                state.tickMs = tickForLevel(newLevel);
                restartLoop();
            }
            spawnPellet();
        } else {
            state.snake.pop();
        }

        updateUI();
        draw();
    }

    function endGame() {
        state.gameOver = true;
        state.started = false;
        stopLoop();
        saveHighScore(state.score);
        state.bonusStreak = 0;
        updateUI();
        draw();
        showOverlay(
            'Fim de jogo',
            'Pontuação: ' + formatPoints(state.score) + ' · Toque para tentar novamente',
            restartGame
        );
    }

    function togglePause() {
        if (state.demoMode || state.gameOver || !state.started) return;
        state.paused = !state.paused;
        updateUI();
        if (state.paused) {
            stopLoop();
            showOverlay('Pausado', 'Toque no ecrã para retomar', function () {
                state.paused = false;
                hideOverlay();
                updateUI();
                startLoop();
            });
        } else {
            hideOverlay();
            startLoop();
        }
    }

    function showOverlay(title, sub, actionFn) {
        if (!overlay) return;
        if (overlayTitle) overlayTitle.textContent = title;
        if (overlaySub) overlaySub.textContent = sub;
        overlay._action = typeof actionFn === 'function' ? actionFn : null;
        overlay.classList.add('is-visible');
    }

    function hideOverlay() {
        if (overlay) {
            overlay.classList.remove('is-visible');
            overlay._action = null;
        }
    }

    function handleOverlayTap(e) {
        if (!overlay || !overlay.classList.contains('is-visible') || !overlay._action) return;
        if (e && e.preventDefault) e.preventDefault();
        overlay._action();
    }

    function startLoop() {
        stopLoop();
        timerId = setInterval(tick, state.tickMs);
    }

    function stopLoop() {
        if (timerId) {
            clearInterval(timerId);
            timerId = null;
        }
    }

    function restartLoop() {
        if (state.started && !state.paused && !state.gameOver) {
            startLoop();
        }
    }

    function onKeyDown(e) {
        var key = e.key;
        if (key === 'ArrowUp') { e.preventDefault(); setDirection(DIRECTION.UP); }
        else if (key === 'ArrowDown') { e.preventDefault(); setDirection(DIRECTION.DOWN); }
        else if (key === 'ArrowLeft') { e.preventDefault(); setDirection(DIRECTION.LEFT); }
        else if (key === 'ArrowRight') { e.preventDefault(); setDirection(DIRECTION.RIGHT); }
        else if (key === 'p' || key === 'P') { e.preventDefault(); togglePause(); }
        else if (key === 'r' || key === 'R') {
            if (state.gameOver || state.started) {
                e.preventDefault();
                restartGame();
            }
        }
    }

    var touchStartX = 0;
    var touchStartY = 0;

    function onTouchStart(e) {
        if (e.touches.length !== 1) return;
        touchStartX = e.touches[0].clientX;
        touchStartY = e.touches[0].clientY;
    }

    function onTouchEnd(e) {
        if (e.changedTouches.length !== 1) return;
        var dx = e.changedTouches[0].clientX - touchStartX;
        var dy = e.changedTouches[0].clientY - touchStartY;
        var threshold = 30;

        if (Math.abs(dx) < threshold && Math.abs(dy) < threshold) {
            handleOverlayTap(e);
            return;
        }

        if (overlay && overlay.classList.contains('is-visible')) return;
        if (state.gameOver || state.paused || !state.started) return;

        if (Math.abs(dx) > Math.abs(dy)) {
            setDirection(dx > 0 ? DIRECTION.RIGHT : DIRECTION.LEFT);
        } else {
            setDirection(dy > 0 ? DIRECTION.DOWN : DIRECTION.UP);
        }
    }

    function bindGameBtn(el, fn) {
        if (!el) return;
        if (window.JogosMobile) {
            window.JogosMobile.bindGameButton(el, fn);
        } else {
            el.addEventListener('click', fn);
        }
    }

    bindGameBtn(btnPause, togglePause);
    bindGameBtn(btnRestart, function () {
        if (state.demoMode) startGame();
        else restartGame();
    });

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

    initDemoState();
    refreshLayout();
    updateUI();
})();
