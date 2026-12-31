(function initVistEditorialFireworks() {
  var canvas = document.getElementById('vistFireworksCanvas');
  if (!canvas || !canvas.getContext) return;
  var ctx = canvas.getContext('2d', { alpha: true });
  if (!ctx) return;

  var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var w = 0;
  var h = 0;
  var dpr = 1;
  var rockets = [];
  var sparks = [];
  var rafId = 0;
  var lastLaunch = 0;
  var paused = false;

  var PALETTES = [
    ['#ffd166', '#ffe8a3', '#ffb703'],
    ['#ff5c8a', '#ff99b8', '#ffd6e0'],
    ['#34d399', '#6ee7b7', '#d1fae5'],
    ['#38bdf8', '#7dd3fc', '#e0f2fe'],
    ['#c084fc', '#e9d5ff', '#f5d0fe'],
    ['#fb923c', '#fdba74', '#fef3c7']
  ];

  var TYPES = ['chrysanthemum', 'willow', 'peony', 'ring', 'crossette', 'palm'];

  function rand(min, max) {
    return min + Math.random() * (max - min);
  }

  function pick(arr) {
    return arr[Math.floor(Math.random() * arr.length)];
  }

  function resize() {
    dpr = Math.min(window.devicePixelRatio || 1, 1.5);
    w = window.innerWidth;
    h = window.innerHeight;
    canvas.width = Math.max(1, Math.floor(w * dpr));
    canvas.height = Math.max(1, Math.floor(h * dpr));
    canvas.style.width = w + 'px';
    canvas.style.height = h + 'px';
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  }

  function spawnBurst(x, y, forcedType) {
    var type = forcedType || pick(TYPES);
    var palette = (type === 'willow' || type === 'palm') ? PALETTES[0] : pick(PALETTES);
    var count = 56;
    if (type === 'peony') count = 64;
    if (type === 'willow') count = 48;
    if (type === 'ring') count = 44;
    if (type === 'crossette') count = 26;
    if (type === 'palm') count = 18;

    for (var i = 0; i < count; i++) {
      var angle = (Math.PI * 2 * i) / count + rand(-0.08, 0.08);
      var speed = rand(1.6, 5.4);
      var drag = 0.965;
      var gravity = 0.045;
      var decay = rand(0.011, 0.02);
      var size = rand(1.4, 2.5);
      var trail = 5;
      var splitAt = 0;

      if (type === 'chrysanthemum') {
        speed = rand(2.4, 5.6);
        drag = 0.968;
        trail = 8;
      } else if (type === 'willow') {
        speed = rand(1.4, 4.0);
        drag = 0.978;
        gravity = 0.072;
        decay = rand(0.007, 0.013);
        trail = 11;
        size = rand(1.3, 2.1);
      } else if (type === 'peony') {
        speed = rand(2.0, 5.2);
        drag = 0.955;
        trail = 3;
        size = rand(1.8, 2.9);
      } else if (type === 'ring') {
        angle = (Math.PI * 2 * i) / count;
        speed = 4.2 + rand(-0.2, 0.2);
        drag = 0.972;
        gravity = 0.022;
        trail = 6;
      } else if (type === 'crossette') {
        speed = rand(2.6, 4.4);
        drag = 0.966;
        decay = 0.018;
        trail = 6;
        splitAt = 0.48;
      } else if (type === 'palm') {
        angle = (Math.PI * 2 * i) / count + rand(-0.05, 0.05);
        speed = rand(3.2, 5.8);
        drag = 0.96;
        gravity = 0.08;
        decay = 0.011;
        trail = 12;
        size = 2.8;
      }

      sparks.push({
        x: x,
        y: y,
        vx: Math.cos(angle) * speed,
        vy: Math.sin(angle) * speed,
        drag: drag,
        gravity: gravity,
        alpha: 1,
        decay: decay,
        color: pick(palette),
        size: size,
        trail: trail,
        history: [{ x: x, y: y }],
        splitAt: splitAt,
        hasSplit: false,
        twinkle: type === 'willow' || type === 'crossette'
      });
    }

    if (type === 'ring') {
      var corePalette = pick(PALETTES);
      for (var c = 0; c < 18; c++) {
        var ca = (Math.PI * 2 * c) / 18;
        var cs = rand(0.9, 2.1);
        sparks.push({
          x: x,
          y: y,
          vx: Math.cos(ca) * cs,
          vy: Math.sin(ca) * cs,
          drag: 0.95,
          gravity: 0.025,
          alpha: 1,
          decay: 0.02,
          color: pick(corePalette),
          size: 1.8,
          trail: 4,
          history: [{ x: x, y: y }],
          splitAt: 0,
          hasSplit: false,
          twinkle: true
        });
      }
    }

    if (sparks.length > 680) {
      sparks.splice(0, sparks.length - 680);
    }
  }

  function launchRocket(preferredZone) {
    var margin = Math.max(48, w * 0.08);
    var startX;
    if (preferredZone === 'left') {
      startX = rand(margin, Math.max(margin + 40, w * 0.24));
    } else if (preferredZone === 'right') {
      startX = rand(Math.min(w - margin - 40, w * 0.76), w - margin);
    } else {
      startX = rand(margin, w - margin);
    }
    rockets.push({
      x: startX,
      y: h + 10,
      vx: rand(-0.7, 0.7),
      vy: rand(-10.5, -13.8),
      targetY: rand(h * 0.12, h * 0.44),
      color: pick(pick(PALETTES)),
      type: pick(TYPES)
    });
  }

  function drawStaticFestiveSky() {
    ctx.clearRect(0, 0, w, h);
    var spots = [
      { x: w * 0.16, y: h * 0.22, t: 'willow' },
      { x: w * 0.84, y: h * 0.2, t: 'ring' },
      { x: w * 0.5, y: h * 0.16, t: 'chrysanthemum' },
      { x: w * 0.28, y: h * 0.34, t: 'peony' },
      { x: w * 0.74, y: h * 0.32, t: 'palm' }
    ];
    for (var i = 0; i < spots.length; i++) {
      spawnBurst(spots[i].x, spots[i].y, spots[i].t);
    }
    for (var step = 0; step < 18; step++) {
      for (var j = 0; j < sparks.length; j++) {
        var sp = sparks[j];
        sp.history.push({ x: sp.x, y: sp.y });
        if (sp.history.length > sp.trail) sp.history.shift();
        sp.vx *= sp.drag;
        sp.vy = sp.vy * sp.drag + sp.gravity;
        sp.x += sp.vx;
        sp.y += sp.vy;
      }
    }
    for (var k = 0; k < sparks.length; k++) {
      var s = sparks[k];
      if (s.history.length > 1) {
        ctx.beginPath();
        ctx.moveTo(s.history[0].x, s.history[0].y);
        for (var m = 1; m < s.history.length; m++) {
          ctx.lineTo(s.history[m].x, s.history[m].y);
        }
        ctx.strokeStyle = s.color;
        ctx.globalAlpha = 0.55;
        ctx.lineWidth = s.size;
        ctx.stroke();
      }
    }
    ctx.globalAlpha = 1;
  }

  function frame(ts) {
    if (paused) return;
    ctx.globalCompositeOperation = 'destination-out';
    ctx.fillStyle = 'rgba(0, 0, 0, 0.2)';
    ctx.fillRect(0, 0, w, h);
    ctx.globalCompositeOperation = 'lighter';

    if (ts - lastLaunch > rand(750, 1450) && rockets.length < 4) {
      lastLaunch = ts;
      var zones = ['left', 'right', 'any', 'left', 'right'];
      launchRocket(pick(zones));
    }

    for (var i = rockets.length - 1; i >= 0; i--) {
      var r = rockets[i];
      var prevX = r.x;
      var prevY = r.y;
      r.x += r.vx;
      r.y += r.vy;
      r.vy += 0.14;

      ctx.beginPath();
      ctx.moveTo(prevX, prevY);
      ctx.lineTo(r.x, r.y);
      ctx.strokeStyle = r.color;
      ctx.globalAlpha = 0.85;
      ctx.lineWidth = 2;
      ctx.stroke();

      if (r.y <= r.targetY || r.vy >= -1.2) {
        spawnBurst(r.x, r.y, r.type);
        rockets.splice(i, 1);
      }
    }

    for (var j = sparks.length - 1; j >= 0; j--) {
      var sp = sparks[j];
      sp.history.push({ x: sp.x, y: sp.y });
      if (sp.history.length > sp.trail) sp.history.shift();
      sp.vx *= sp.drag;
      sp.vy = sp.vy * sp.drag + sp.gravity;
      sp.x += sp.vx;
      sp.y += sp.vy;
      sp.alpha -= sp.decay;

      if (sp.splitAt > 0 && !sp.hasSplit && sp.alpha <= sp.splitAt) {
        sp.hasSplit = true;
        for (var sIdx = 0; sIdx < 4; sIdx++) {
          var sa = (Math.PI * 0.5) * sIdx + rand(-0.2, 0.2);
          sparks.push({
            x: sp.x,
            y: sp.y,
            vx: Math.cos(sa) * rand(1.4, 2.4),
            vy: Math.sin(sa) * rand(1.4, 2.4),
            drag: 0.94,
            gravity: 0.04,
            alpha: 0.9,
            decay: 0.028,
            color: sp.color,
            size: 1.5,
            trail: 4,
            history: [{ x: sp.x, y: sp.y }],
            splitAt: 0,
            hasSplit: true,
            twinkle: true
          });
        }
      }

      if (sp.alpha <= 0.02) {
        sparks.splice(j, 1);
        continue;
      }

      var drawAlpha = sp.twinkle ? sp.alpha * rand(0.65, 1) : sp.alpha;
      if (sp.history.length > 1) {
        ctx.beginPath();
        ctx.moveTo(sp.history[0].x, sp.history[0].y);
        for (var t = 1; t < sp.history.length; t++) {
          ctx.lineTo(sp.history[t].x, sp.history[t].y);
        }
        ctx.strokeStyle = sp.color;
        ctx.globalAlpha = drawAlpha * 0.82;
        ctx.lineWidth = sp.size;
        ctx.lineCap = 'round';
        ctx.stroke();
      }

      ctx.beginPath();
      ctx.arc(sp.x, sp.y, sp.size * 0.72, 0, Math.PI * 2);
      ctx.fillStyle = sp.color;
      ctx.globalAlpha = drawAlpha;
      ctx.fill();
    }

    ctx.globalAlpha = 1;
    rafId = window.requestAnimationFrame(frame);
  }

  resize();
  window.addEventListener('resize', resize, { passive: true });
  document.addEventListener('visibilitychange', function () {
    paused = document.hidden;
    if (!paused && !reducedMotion) {
      rafId = window.requestAnimationFrame(frame);
    } else if (rafId) {
      window.cancelAnimationFrame(rafId);
    }
  });

  if (reducedMotion) {
    drawStaticFestiveSky();
  } else {
    spawnBurst(w * 0.18, h * 0.22, 'willow');
    spawnBurst(w * 0.82, h * 0.2, 'ring');
    rafId = window.requestAnimationFrame(frame);
  }
})();
