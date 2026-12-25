/* Draws a 1% Space Club certificate on a canvas and offers a PNG download. */
(function () {
  var box = document.getElementById('certbox');
  if (!box) return;
  var D = box.dataset;
  function img(src) { return new Promise(function (ok) { var i = new Image(); i.onload = function () { ok(i); }; i.onerror = function () { ok(null); }; i.src = src; }); }
  function fonts() {
    if (!document.fonts || !document.fonts.load) return Promise.resolve();
    return Promise.all(['700 120px "Barlow Condensed"', '400 30px Barlow', '500 28px Barlow', '600 30px Barlow'].map(function (f) { return document.fonts.load(f); })).catch(function () {});
  }
  Promise.all([fonts(), img('assets/sdro.png'), img('assets/sig.png')]).then(function (r) {
    var iS = r[1], iG = r[2];
    var BC = '"Barlow Condensed",Barlow,Arial,sans-serif', BF = 'Barlow,Arial,sans-serif';
    var W = 2000, H = 1414, c = document.createElement('canvas'); c.width = W; c.height = H;
    var x = c.getContext('2d');
    var NAVY = '#071029', BLUE = '#1E4FB8', ORANGE = '#FF7A1A', INK = '#3A4560', MUTED = '#6B7591';
    var seed = 11; function rnd() { seed = (seed * 16807) % 2147483647; return seed / 2147483647; }
    function ls(v) { if ('letterSpacing' in x) x.letterSpacing = v; }
    x.fillStyle = '#fff'; x.fillRect(0, 0, W, H);
    x.fillStyle = 'rgba(30,79,184,.07)';
    for (var gy = 40; gy < H; gy += 36) for (var gx = 40; gx < 1350; gx += 36) if (rnd() < .5) { x.beginPath(); x.arc(gx, gy, 1.6, 0, 7); x.fill(); }
    x.fillStyle = 'rgba(255,255,255,.82)'; x.fillRect(0, 0, 1350, H);
    var bx = 1390, bw = 500;
    var bg = x.createRadialGradient(bx + bw * .8, 0, 20, bx + bw * .8, 0, 900);
    bg.addColorStop(0, '#24489c'); bg.addColorStop(.55, '#0d1a44'); bg.addColorStop(1, NAVY);
    x.fillStyle = bg; x.fillRect(bx, 0, bw, H);
    for (var i = 0; i < 170; i++) { var sx = bx + rnd() * bw, sy = rnd() * H, rr = rnd() < .9 ? rnd() * 1.6 + .4 : rnd() * 2.2 + 1.4; x.fillStyle = 'rgba(243,246,252,' + (.35 + rnd() * .6) + ')'; x.beginPath(); x.arc(sx, sy, rr, 0, 7); x.fill(); }
    var cx = bx + bw / 2, cy = 627;
    x.save(); x.strokeStyle = 'rgba(79,209,232,.35)'; x.setLineDash([4, 12]); x.lineWidth = 2; x.beginPath(); x.arc(cx, cy, 230, 0, 7); x.stroke(); x.restore();
    var pg = x.createRadialGradient(cx + 150, cy - 190, 4, cx + 162, cy - 178, 34); pg.addColorStop(0, '#9cc2ff'); pg.addColorStop(1, '#2F6BFF');
    x.fillStyle = pg; x.beginPath(); x.arc(cx + 163, cy - 163, 30, 0, 7); x.fill();
    x.fillStyle = '#d9620c';
    [-1, 1].forEach(function (s) { x.beginPath(); x.moveTo(cx + s * 22, cy + 120); x.lineTo(cx + s * 92, cy + 120); x.lineTo(cx + s * 92, cy + 330); x.lineTo(cx + s * 57, cy + 295); x.lineTo(cx + s * 22, cy + 330); x.closePath(); x.fill(); });
    x.save(); x.shadowColor = 'rgba(0,0,0,.35)'; x.shadowBlur = 30; x.fillStyle = ORANGE; x.beginPath();
    for (var k = 0; k < 48; k++) { var an = k / 48 * Math.PI * 2, r2 = k % 2 ? 158 : 170; x.lineTo(cx + r2 * Math.cos(an), cy + r2 * Math.sin(an)); }
    x.closePath(); x.fill(); x.restore();
    x.strokeStyle = 'rgba(255,255,255,.9)'; x.lineWidth = 3; x.beginPath(); x.arc(cx, cy, 140, 0, 7); x.stroke();
    x.lineWidth = 1.5; x.setLineDash([3, 7]); x.beginPath(); x.arc(cx, cy, 126, 0, 7); x.stroke(); x.setLineDash([]);
    x.fillStyle = '#fff'; x.textAlign = 'center';
    x.font = '600 17px ' + BF; ls('3px'); x.fillText('SDRO SPACE SCHOOL', cx, cy - 52);
    x.font = '700 86px ' + BC; ls('1px'); x.fillText('1%', cx, cy + 22);
    x.font = '700 34px ' + BC; ls('3px'); x.fillText('SPACE CLUB', cx, cy + 62);
    x.font = '600 19px ' + BF; ls('4px'); x.fillText('★ ' + (D.year || '') + ' ★', cx, cy + 98);
    ls('0px'); x.textAlign = 'left';
    var L = 130, MW = 1120;
    if (iS) { var h1 = 74, w1 = iS.width * h1 / iS.height; x.drawImage(iS, L, 110, w1, h1); x.fillStyle = NAVY; x.font = '600 34px ' + BC; ls('6px'); x.fillText('SPACE SCHOOL', L + w1 + 18, 162); ls('0px'); }
    x.fillStyle = MUTED; x.font = '500 28px ' + BF; x.fillText(D.date || '', L, 262);
    var fs = 124; x.font = '700 ' + fs + 'px ' + BC;
    while (x.measureText(D.name).width > MW && fs > 60) { fs -= 4; x.font = '700 ' + fs + 'px ' + BC; }
    x.fillStyle = NAVY; x.fillText(D.name, L, 440);
    x.fillStyle = ORANGE; x.fillRect(L, 480, 96, 7);
    x.fillStyle = INK; x.font = '400 34px ' + BF; x.fillText('is awarded this certificate for', L, 572);
    var ts = 104; x.font = '700 ' + ts + 'px ' + BC; ls('2px');
    var title = (D.title || '').toUpperCase();
    while (x.measureText(title).width > MW && ts > 56) { ts -= 4; x.font = '700 ' + ts + 'px ' + BC; }
    x.fillStyle = BLUE; x.fillText(title, L, 682); ls('0px');
    x.fillStyle = INK; x.font = '400 30px ' + BF;
    var desc = D.desc || 'as a member of the 1% Space Club by SDRO, for curiosity, effort and scientific thinking in space science missions.';
    var y = 760, line = '';
    desc.split(' ').forEach(function (w) { var t = line ? line + ' ' + w : w; if (x.measureText(t).width > MW && line) { x.fillText(line, L, y); line = w; y += 46; } else line = t; });
    x.fillText(line, L, y);
    var sy = 1070;
    if (iG) { var h2 = 130, w2 = iG.width * h2 / iG.height; x.drawImage(iG, L - 6, sy, w2, h2); }
    x.fillStyle = '#C9D2E4'; x.fillRect(L, sy + 138, 460, 2);
    x.fillStyle = NAVY; x.font = '600 32px ' + BF; x.fillText('Sarvesh Bhardwaj', L, sy + 182);
    x.fillStyle = MUTED; x.font = '400 24px ' + BF; x.fillText('Program Lead, SDRO Space School', L, sy + 218);
    x.fillStyle = '#8A93A8'; x.font = '400 22px ' + BF; x.fillText('Certificate ID: ' + (D.code || '') + '   ·   Verify at sdro.live/club/cert.php?c=' + (D.code || ''), L, 1352);
    var out = document.getElementById('certimg');
    out.src = c.toDataURL('image/png');
    out.hidden = false;
    var dl = document.getElementById('certdl');
    dl.href = out.src; dl.download = ('1pct-space-club-certificate-' + (D.name || '') + '.png').replace(/[^A-Za-z0-9.\-]+/g, '-');
    dl.hidden = false;
    var wait = document.getElementById('certwait'); if (wait) wait.hidden = true;
  });
})();
