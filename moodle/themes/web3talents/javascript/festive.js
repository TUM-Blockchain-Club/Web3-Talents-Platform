// Falling snow for the New Year season. Loaded only by theme_web3talents\festive.
// Layering and colour live in web3talents.scss; this file only draws.
(function() {
    'use strict';

    var still = window.matchMedia('(prefers-reduced-motion: reduce)');
    if (still.matches || !document.body.classList.contains('w3t-festive')) {
        return;
    }

    var canvas = document.createElement('canvas');
    var ctx = canvas.getContext('2d');
    if (!ctx) {
        return;
    }
    canvas.className = 'w3t-snow';
    canvas.setAttribute('aria-hidden', 'true');
    document.body.appendChild(canvas);

    var SPRITE = 64;
    var colour = window.getComputedStyle(canvas).color;
    var sprites = [[0.55, 0.3], [0.4, 0.22], [0.68, 0.18]].map(drawCrystal);
    var dot = drawDot();
    var flakes = [];
    var width = 0;
    var height = 0;
    var breeze = 0;
    var pointerX = null;
    var last = 0;
    var frame = 0;

    function newSprite() {
        var sprite = document.createElement('canvas');
        sprite.width = sprite.height = SPRITE;
        var pen = sprite.getContext('2d');
        pen.translate(SPRITE / 2, SPRITE / 2);
        pen.strokeStyle = pen.fillStyle = colour;
        return {image: sprite, pen: pen};
    }

    // A six-armed crystal. The shape gives where the branches sit on an arm and how long they are.
    function drawCrystal(shape) {
        var sprite = newSprite();
        var pen = sprite.pen;
        var arm = SPRITE / 2 - 4;
        pen.lineWidth = 3.5;
        pen.lineCap = 'round';
        for (var i = 0; i < 6; i++) {
            pen.beginPath();
            pen.moveTo(0, 0);
            pen.lineTo(0, -arm);
            [shape[0], shape[0] + 0.25].forEach(function(at, index) {
                var reach = arm * shape[1] * (index ? 0.7 : 1);
                pen.moveTo(-reach, -arm * at - reach);
                pen.lineTo(0, -arm * at);
                pen.lineTo(reach, -arm * at - reach);
            });
            pen.stroke();
            pen.rotate(Math.PI / 3);
        }
        return sprite.image;
    }

    function drawDot() {
        var sprite = newSprite();
        sprite.pen.beginPath();
        sprite.pen.arc(0, 0, SPRITE / 4, 0, Math.PI * 2);
        sprite.pen.fill();
        return sprite.image;
    }

    // Depth runs from 0 (far: small, slow, faint) to 1 (near).
    function newFlake() {
        var depth = Math.pow(Math.random(), 1.6);
        return {
            x: Math.random() * width,
            y: Math.random() * height,
            depth: depth,
            size: 7 + depth * 17,
            speed: 18 + depth * 42,
            sway: 6 + Math.random() * 16,
            phase: Math.random() * Math.PI * 2,
            spin: (Math.random() - 0.5) * 0.9,
            angle: Math.random() * Math.PI,
            image: depth < 0.25 ? dot : sprites[Math.floor(Math.random() * sprites.length)]
        };
    }

    function resize() {
        var ratio = Math.min(window.devicePixelRatio || 1, 2);
        var oldwidth = width;
        var oldheight = height;
        width = window.innerWidth;
        height = window.innerHeight;
        canvas.width = Math.round(width * ratio);
        canvas.height = Math.round(height * ratio);
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);

        // Phone browsers resize when the address bar hides, so keep the flakes in place.
        flakes.forEach(function(flake) {
            flake.x *= width / oldwidth;
            flake.y *= height / oldheight;
        });
        var count = Math.round(Math.min(110, Math.max(36, width * height / 11000)));
        flakes.length = Math.min(flakes.length, count);
        while (flakes.length < count) {
            flakes.push(newFlake());
        }
    }

    function draw(now) {
        var step = Math.min((now - last) / 1000, 0.05);
        last = now;
        breeze *= Math.pow(0.35, step);
        ctx.clearRect(0, 0, width, height);
        flakes.forEach(function(flake) {
            var near = 0.4 + flake.depth * 0.6;
            var wind = Math.sin(now / 9000) * 14 + breeze;
            flake.phase += step * 0.9;
            flake.angle += flake.spin * step;
            flake.y += flake.speed * step;
            flake.x += (wind * near + Math.cos(flake.phase) * flake.sway) * step;
            if (flake.y > height + flake.size) {
                flake.y = -flake.size;
                flake.x = Math.random() * width;
            }
            if (flake.x > width + flake.size) {
                flake.x = -flake.size;
            } else if (flake.x < -flake.size) {
                flake.x = width + flake.size;
            }
            ctx.save();
            ctx.globalAlpha = 0.35 + flake.depth * 0.5;
            ctx.translate(flake.x, flake.y);
            ctx.rotate(flake.angle);
            ctx.drawImage(flake.image, -flake.size / 2, -flake.size / 2, flake.size, flake.size);
            ctx.restore();
        });
        frame = window.requestAnimationFrame(draw);
    }

    function start() {
        window.cancelAnimationFrame(frame);
        if (!document.hidden && !still.matches) {
            last = window.performance.now();
            frame = window.requestAnimationFrame(draw);
        } else {
            ctx.clearRect(0, 0, width, height);
        }
    }

    // A quick mouse move stirs up a little wind.
    document.addEventListener('pointermove', function(event) {
        if (event.pointerType === 'mouse') {
            if (pointerX !== null) {
                breeze = Math.max(-140, Math.min(140, breeze + (event.clientX - pointerX) * 0.25));
            }
            pointerX = event.clientX;
        }
    }, {passive: true});
    document.addEventListener('visibilitychange', start);
    still.addEventListener('change', start);
    window.addEventListener('resize', resize);

    resize();
    start();
})();
