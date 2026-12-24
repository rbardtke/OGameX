// Lobby 3D background, built with Three.js (npm run build:lobby-scene).
// The page shows the sky at once: a prepared picture of stars and nebula plus the sun's glow, in CSS (#sky).
// This script draws the objects on a transparent canvas over it: asteroids from the first frame, then the moon
// and the lava planet fade in once their surfaces are computed. The sky picture moves with the camera.
// lobby.js loads this file as soon as the page is parsed, and only when the browser has WebGL2.
//
// Test hooks: window.OGX_SCENE = { time: <seconds> } freezes the clock (screenshots); window.OGX_SCENE_READY is
// true once everything is drawn. With a frozen clock, window.OGX_SCENE_DRAW(time, x, y) draws one frame at that
// time and pointer position (-1..1), for recordings. window.OGX_SCENE = { sky: true, time: 40 } draws only the
// stars and nebula, opaque, with 12% extra on every side: a screenshot of that at 4800x1600 is
// resources/assets/sky.webp (cwebp -q 80 -m 6).
import {
    AdditiveBlending, AmbientLight, BackSide, BufferAttribute, BufferGeometry, Camera, Color, DirectionalLight,
    Float32BufferAttribute, HalfFloatType, IcosahedronGeometry, InstancedMesh, LinearFilter, LinearMipmapLinearFilter,
    Matrix3, Matrix4, Mesh, MeshStandardMaterial, PerspectiveCamera, PlaneGeometry, PointLight, Points, Quaternion,
    RepeatWrapping, ClampToEdgeWrapping, ACESFilmicToneMapping, Scene, ShaderMaterial, SphereGeometry, Vector2, Vector3,
    WebGLRenderer, WebGLRenderTarget, Object3D, CustomBlending, OneFactor, ZeroFactor,
} from 'three';
import { EffectComposer } from 'three/addons/postprocessing/EffectComposer.js';
import { RenderPass } from 'three/addons/postprocessing/RenderPass.js';
import { UnrealBloomPass } from 'three/addons/postprocessing/UnrealBloomPass.js';
import { OutputPass } from 'three/addons/postprocessing/OutputPass.js';
import { FXAAPass } from 'three/addons/postprocessing/FXAAPass.js';
import { mergeVertices } from 'three/addons/utils/BufferGeometryUtils.js';
import * as S from './shaders.js';

const canvas = document.getElementById('space');
const opts = window.OGX_SCENE || {};
const skyMode = opts.sky === true;

function start() {
    if (!canvas) return;
    const phone = matchMedia('(pointer: coarse)').matches || innerWidth < 760;
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const fixedTime = typeof opts.time === 'number' ? opts.time : null;

    let renderer;
    try {
        renderer = new WebGLRenderer({ canvas, antialias: false, alpha: !skyMode, powerPreference: 'default' });
    } catch (e) {
        return;
    }
    if (!renderer.capabilities.isWebGL2) return;
    renderer.setClearColor(0x000000, skyMode ? 1 : 0);
    // what the scene is doing, for support: window.OGX_SCENE_INFO, shown on the page with ?scene-debug
    const info = window.OGX_SCENE_INFO = {
        state: 'starting', reducedMotion: still, touch: matchMedia('(pointer: coarse)').matches, phone,
        scriptAtMs: Math.round(performance.now()), firstFrameMs: 0, shadersReadyMs: 0, moonMs: 0, readyAtMs: 0, frameMs: 0, quality: 1, pixelRatio: 0, pointerEvents: 0, tiltEvents: 0,
        renderer: renderer.getContext().getParameter(renderer.getContext().RENDERER),
    };
    if (/[?&]scene-debug/.test(location.search)) showInfo(info, renderer.getContext());
    // resolution: capped by device pixel ratio and by a pixel budget (large monitors), times a quality factor
    // that drops while the GPU cannot keep up
    const dpr = window.devicePixelRatio || 1;
    const dprCap = Math.min(dpr, phone ? 1.25 : dpr > 1.3 ? 1.25 : 1);
    const BUDGET = phone ? 1.3e6 : 2.6e6;
    let quality = 1;
    const ratioFor = () => skyMode ? 1 : Math.max(.35, Math.min(dprCap, Math.sqrt(BUDGET / (innerWidth * innerHeight))) * quality);
    let pixelRatio = ratioFor();
    renderer.setPixelRatio(pixelRatio);
    renderer.toneMapping = ACESFilmicToneMapping;
    renderer.toneMappingExposure = .95;
    const maxAniso = renderer.capabilities.getMaxAnisotropy();

    const scene = new Scene();
    const FOV = 22, CAM_Z = 20;
    // the sky picture covers 12% more than the window on each side (the page's #sky layer), so it can move
    const SKY_FOV = 2 * Math.atan(1.24 * Math.tan(FOV * Math.PI / 360)) * 180 / Math.PI;
    const camera = new PerspectiveCamera(skyMode ? SKY_FOV : FOV, innerWidth / innerHeight, .1, 1000);
    camera.position.set(0, 0, CAM_Z);

    // ---- textures baked on the GPU, a strip per frame so the page never stalls
    const quad = new Mesh(new PlaneGeometry(2, 2));
    const bakeScene = new Scene(); bakeScene.add(quad);
    const bakeCam = new Camera();
    const target = (w, h, type) => {
        const rt = new WebGLRenderTarget(w, h, {
            type, depthBuffer: false, generateMipmaps: true, minFilter: LinearMipmapLinearFilter, magFilter: LinearFilter,
            wrapS: RepeatWrapping, wrapT: ClampToEdgeWrapping,
        });
        rt.texture.anisotropy = maxAniso;
        return rt;
    };
    const bakeMat = (fragmentShader, uniforms = {}) => new ShaderMaterial({ vertexShader: S.bakeVertex, fragmentShader, uniforms, depthTest: false, depthWrite: false });
    const PW = phone ? 1024 : 2048, PH = PW / 2;
    const planetMat = bakeMat(S.planetBake, { mode: { value: 0 } });
    const planetAlbedo = target(PW, PH, HalfFloatType), planetEmis = target(PW, PH);
    const moonTex = target(512, 256);
    const skyTex = skyMode ? target(2048, 1024) : null;
    const shown = { moon: 0, planet: 0 };                                // when each object's surface was finished
    const jobs = skyMode ? [{ mat: bakeMat(S.skyBake), mode: 0, rt: skyTex, strips: 4 }] : [
        { mat: bakeMat(S.moonBake, { mode: { value: 0 } }), mode: 0, rt: moonTex, strips: 1, done: () => { shown.moon = performance.now(); info.moonMs = Math.round(shown.moon); } },
        { mat: planetMat, mode: 0, rt: planetAlbedo, strips: 4 },
        { mat: planetMat, mode: 1, rt: planetEmis, strips: 4, done: () => { shown.planet = performance.now(); } },
    ];
    const strips = [];
    jobs.forEach(j => { for (let i = 0; i < j.strips; i++) strips.push({ ...j, i }); });
    const bakeStrip = (s) => {
        const h = s.rt.height / s.strips;
        quad.material = s.mat;
        if (s.mat.uniforms.mode) s.mat.uniforms.mode.value = s.mode;
        s.rt.scissor.set(0, Math.floor(s.i * h), s.rt.width, Math.ceil(h));
        s.rt.scissorTest = true;
        renderer.setRenderTarget(s.rt);
        renderer.render(bakeScene, bakeCam);
        renderer.setRenderTarget(null);
        if (s.i === s.strips - 1 && s.done) s.done();
    };

    // ---- sky: nebula sphere and stars (only to make the sky picture; the page shows that picture)
    let starMat = null;
    if (skyMode) {
        const sky = new Mesh(new SphereGeometry(400, 64, 32), new ShaderMaterial({
            vertexShader: S.simpleVertex, fragmentShader: S.skyFragment, uniforms: { map: { value: skyTex.texture } },
            side: BackSide, depthWrite: false,
        }));
        sky.renderOrder = -2;
        scene.add(sky);

        const starCount = 90000;                                              // for a 4800x1600 picture
        const sp = new Float32Array(starCount * 3), ss = new Float32Array(starCount), st = new Float32Array(starCount * 3), sph = new Float32Array(starCount);
        const rnd = mulberry(7);
        for (let i = 0; i < starCount; i++) {
            const u = rnd() * 2 - 1, a = rnd() * Math.PI * 2, r = Math.sqrt(1 - u * u);
            sp.set([Math.cos(a) * r * 300, u * 300, Math.sin(a) * r * 300], i * 3);
            const big = rnd() > .992;
            ss[i] = big ? 5 + rnd() * 4 : 1.3 + Math.pow(rnd(), 3) * 3;
            const warm = rnd();
            const b = big ? 3.2 : .35 + Math.pow(rnd(), 2) * 1.6;
            st.set([(.7 + .3 * warm) * b, (.78 + .05 * warm) * b, (1 - .4 * warm) * b], i * 3);
            sph[i] = rnd();
        }
        const starGeo = new BufferGeometry();
        starGeo.setAttribute('position', new BufferAttribute(sp, 3));
        starGeo.setAttribute('size', new BufferAttribute(ss, 1));
        starGeo.setAttribute('tint', new BufferAttribute(st, 3));
        starGeo.setAttribute('phase', new BufferAttribute(sph, 1));
        starMat = new ShaderMaterial({
            vertexShader: S.starsVertex, fragmentShader: S.starsFragment,
            uniforms: { time: { value: 0 }, pr: { value: pixelRatio } }, blending: AdditiveBlending, depthWrite: false, transparent: true,
        });
        const stars = new Points(starGeo, starMat);
        stars.renderOrder = -1;
        scene.add(stars);
    }

    // ---- sun: drawn by the page (CSS, part of the sky); here only its position, for the light
    const sun = new Object3D();
    const sunLight = new DirectionalLight(0xfff1e0, 3.2);
    scene.add(sunLight, sunLight.target);
    scene.add(new AmbientLight(0x3a4a66, .7));
    const fill = new DirectionalLight(0x9fb2d6, .9);              // soft light from the viewer's side, so rocks are not black
    fill.position.set(-8, 6, 20);
    scene.add(fill);
    const lavaLight = new PointLight(0xff5a1e, 60, 0, 2);
    scene.add(lavaLight);

    // ---- lava planet
    const sunDir = new Vector3();
    const planetUniforms = {
        albedoMap: { value: planetAlbedo.texture }, emisMap: { value: planetEmis.texture }, texel: { value: new Vector2(1 / PW, 1 / PH) },
        sunDir: { value: sunDir }, sunCol: { value: new Color(1, .93, .84) }, time: { value: 0 }, glow: { value: 1.25 }, objRot: { value: new Matrix3() },
        appear: { value: 0 },
    };
    const planetTilt = new Object3D();
    planetTilt.rotation.set(.3, 0, -.18);
    const seg = phone ? [128, 96] : [192, 128];
    const planet = new Mesh(new SphereGeometry(1, seg[0], seg[1]), new ShaderMaterial({
        vertexShader: S.planetVertex, fragmentShader: S.planetFragment, uniforms: planetUniforms,
    }));
    const atmo = new Mesh(new SphereGeometry(1.05, 96, 64), new ShaderMaterial({
        vertexShader: S.simpleVertex, fragmentShader: S.atmoFragment, uniforms: { sunDir: { value: sunDir }, appear: planetUniforms.appear },
        // adds light without changing the canvas's transparency, so the haze shows over the sky picture
        blending: CustomBlending, blendSrc: OneFactor, blendDst: OneFactor, blendSrcAlpha: ZeroFactor, blendDstAlpha: OneFactor,
        transparent: true, depthWrite: false, side: BackSide,
    }));
    planetTilt.add(planet);
    const planetGroup = new Object3D();
    planetGroup.add(planetTilt, atmo);
    planetGroup.visible = false;                                          // until its surface is computed
    if (!skyMode) scene.add(planetGroup);

    // ---- moon
    const moon = new Mesh(new SphereGeometry(1, 64, 48), new ShaderMaterial({
        vertexShader: S.simpleVertex,
        fragmentShader: /* glsl */ `
uniform sampler2D map; uniform vec3 sunDir, toPlanet; uniform float texel, appear; varying vec2 vUv; varying vec3 vNormW;
void main(){
  vec4 a = texture2D(map, vUv); vec3 alb = a.rgb*a.rgb;
  float hu = texture2D(map, vUv + vec2(texel, 0.)).a - a.a, hv = texture2D(map, vUv + vec2(0., texel)).a - a.a;
  vec3 n = normalize(vNormW);
  vec3 t = normalize(vec3(n.z, 0., -n.x) + 1e-5); vec3 b = normalize(cross(n, t));
  n = normalize(n - 3.5*(hu*t + hv*b));
  vec3 col = alb * (vec3(1.,.94,.86)*2.4*max(dot(n, sunDir), 0.) + vec3(1.,.3,.08)*.35*max(dot(n, toPlanet), 0.) + .01);
  gl_FragColor = vec4(col*appear, appear);
}`,
        uniforms: { map: { value: moonTex.texture }, sunDir: { value: new Vector3() }, toPlanet: { value: new Vector3() }, texel: { value: 1 / 512 }, appear: { value: 0 } },
    }));
    moon.visible = false;
    if (!skyMode) scene.add(moon);

    // ---- asteroids: a few rock shapes, drawn many times
    const shapes = phone ? 3 : 4;
    const counts = { far: phone ? 70 : 170, hero: phone ? 4 : 7, near: phone ? 4 : 8 };
    const rockMat = new MeshStandardMaterial({ color: 0x8c8076, roughness: .93, metalness: 0, vertexColors: true });
    const rocks = [];
    for (let k = 0; k < shapes; k++) {
        const per = Math.ceil((counts.far + counts.hero + counts.near) / shapes);
        const mesh = new InstancedMesh(rockGeometry(k * 13.7 + 1, phone ? 3 : 4), rockMat, per);
        mesh.frustumCulled = false;
        if (!skyMode) scene.add(mesh);
        rocks.push({ mesh, items: [] });
    }
    const rr = mulberry(21);
    for (let i = 0; i < counts.far + counts.hero + counts.near; i++) {
        const near = i >= counts.far + counts.hero, hero = !near && i >= counts.far;
        const item = {
            p: new Vector3((rr() * 2 - 1) * 34, (rr() * 2 - 1) * 16, near ? 6 + rr() * 3 : hero ? -7 - rr() * 6 : -6 - Math.pow(rr(), 1.6) * 34),
            v: new Vector3(-(.25 + rr() * .5), -(.06 + rr() * .14), 0).multiplyScalar(near ? .6 : 1),
            axis: new Vector3(rr() - .5, rr() - .5, rr() - .5).normalize(),
            spin: (rr() * .6 + .1) * (rr() > .5 ? 1 : -1),
            s: near ? .035 + rr() * .05 : hero ? .28 + rr() * .2 : .06 + Math.pow(rr(), 1.5) * .26,
            q: new Quaternion().setFromAxisAngle(new Vector3(rr(), rr(), rr()).normalize(), rr() * 6.3),
        };
        rocks[i % shapes].items.push(item);
    }
    rocks.forEach(r => { r.mesh.count = r.items.length; });

    // ---- post: bloom, tone mapping, FXAA. The canvas is transparent where there is no object, so the glow of the
    // lava adds onto the sky picture; the vignette is a CSS layer over both.
    const rtOpts = { type: HalfFloatType, samples: 0 };
    const composer = new EffectComposer(renderer, new WebGLRenderTarget(innerWidth * pixelRatio, innerHeight * pixelRatio, rtOpts));
    composer.setPixelRatio(pixelRatio);
    composer.addPass(new RenderPass(scene, camera));
    const bloom = new UnrealBloomPass(new Vector2(innerWidth / 2, innerHeight / 2), .55, .45, .95);
    composer.addPass(bloom);
    composer.addPass(new OutputPass());
    composer.addPass(new FXAAPass());

    // ---- layout: same composition as before; the planet sits low on the right (low in the middle on phones)
    const view = { R: 4, H: 4 };
    const layout = () => {
        const w = innerWidth, h = innerHeight, aspect = w / h;
        pixelRatio = ratioFor();
        renderer.setPixelRatio(pixelRatio);
        composer.setPixelRatio(pixelRatio);
        if (starMat) starMat.uniforms.pr.value = pixelRatio;
        renderer.setSize(w, h, false);
        composer.setSize(w, h);
        bloom.resolution.set(w / 2, h / 2);
        camera.aspect = aspect;
        camera.position.set(0, 0, CAM_Z);
        camera.lookAt(0, 0, 0);
        camera.updateProjectionMatrix();
        const H = CAM_Z * Math.tan(FOV * Math.PI / 360) * 2;               // view height at the planet's depth
        const portrait = aspect < 1;
        const pc = portrait ? [.2, -.58] : [aspect * .5 - .2, -.42];
        view.R = (portrait ? .46 : .6) * H;
        view.H = H;
        planetGroup.position.set(pc[0] * H, pc[1] * H, 0);
        planetGroup.scale.setScalar(view.R);
        lavaLight.position.copy(planetGroup.position);
        const dir = new Vector3(portrait ? -.7 : -.86, portrait ? .86 : .9, .5).unproject(camera).sub(camera.position).normalize();
        sun.position.copy(camera.position).addScaledVector(dir, 220);       // where the page draws the sun
        sunLight.position.copy(sun.position);
        sunLight.target.position.copy(planetGroup.position);
        sunDir.copy(sun.position).sub(planetGroup.position).normalize();
        moon.material.uniforms.sunDir.value.copy(sunDir);
    };
    layout();

    // ---- input: mouse parallax, tilt on phones
    const aim = new Vector2(), cur = new Vector2();
    addEventListener('pointermove', () => { window.OGX_SCENE_INFO.pointerEvents++; });
    addEventListener('pointermove', e => aim.set(e.clientX / innerWidth * 2 - 1, -(e.clientY / innerHeight * 2 - 1)));
    // tilt only steers on touch devices: laptops with a tilt sensor would otherwise override the mouse
    if (matchMedia('(pointer: coarse)').matches) {
        addEventListener('deviceorientation', e => {
            window.OGX_SCENE_INFO.tiltEvents++;
            if (e.gamma != null) aim.set(Math.max(-1, Math.min(1, e.gamma / 30)), Math.max(-1, Math.min(1, (e.beta - 45) / 30)));
        });
    }

    const m = new Matrix4(), q = new Quaternion(), sc = new Vector3(), tmp = new Vector3();
    const skyEl = skyMode ? null : document.getElementById('sky');
    const t0 = performance.now();
    let ready = false, running = true, readyAt = 0;

    const draw = (now) => {
        const t = fixedTime !== null ? opts.time : 30 + (now - t0) / 1000;
        // with reduce motion on, the camera does not follow the pointer or sway; the scene itself still moves slowly
        if (!still) cur.lerp(aim, fixedTime !== null ? 1 : .045);
        const sway = still ? new Vector2() : new Vector2(Math.sin(t * .11) * .18, Math.sin(t * .083) * .1);
        camera.position.set(cur.x * .6 + sway.x, cur.y * .4 + sway.y, CAM_Z);
        camera.lookAt(0, 0, 0);

        planet.rotation.y = 5.48 + t * .008;
        planet.updateMatrixWorld(true);
        planetUniforms.objRot.value.setFromMatrix4(planet.matrixWorld);
        planetUniforms.time.value = t;
        if (starMat) starMat.uniforms.time.value = t;
        // the sky picture is at infinity: it shifts by the camera's turn
        if (skyEl) {
            const f = innerHeight / 2 / Math.tan(FOV * Math.PI / 360);
            skyEl.style.transform = 'translate3d(' + (f * camera.position.x / CAM_Z).toFixed(1) + 'px,' + (-f * camera.position.y / CAM_Z).toFixed(1) + 'px,0)';
        }
        // the moon and the planet fade in once their surfaces are computed
        const fade = (at) => (!at ? 0 : fixedTime !== null ? 1 : Math.min(1, (now - at) / 700));
        moon.visible = shown.moon > 0;
        moon.material.uniforms.appear.value = fade(shown.moon);
        planetGroup.visible = shown.planet > 0;
        planetUniforms.appear.value = fade(shown.planet);

        const ma = t * .035 + 1.9;
        moon.position.copy(planetGroup.position).add(tmp.set(Math.cos(ma) * 2.3, .95 + Math.sin(ma) * .25, Math.sin(ma) * 2.3).multiplyScalar(view.R));
        moon.scale.setScalar(view.R * .075);
        moon.rotation.y = t * .05;
        moon.material.uniforms.toPlanet.value.copy(planetGroup.position).sub(moon.position).normalize();

        const W = 34, Hh = 16;
        for (const r of rocks) {
            r.items.forEach((it, i) => {
                // position follows from the time, so a frozen clock gives the same picture every time
                tmp.set(wrap(it.p.x + it.v.x * t, W), wrap(it.p.y + it.v.y * t, Hh), it.p.z);
                q.setFromAxisAngle(it.axis, t * it.spin).multiply(it.q);
                m.compose(tmp, q, sc.setScalar(it.s));
                r.mesh.setMatrixAt(i, m);
            });
            r.mesh.instanceMatrix.needsUpdate = true;
        }
        composer.render();
    };

    // the surfaces are computed after the shaders are ready; compileAsync compiles them in the background where the
    // browser allows it (KHR_parallel_shader_compile), so the asteroids keep moving meanwhile
    let warmed = skyMode, firstFrame = false;
    const warmUp = () => {
        // without the extension compileAsync would only add a console warning: compile while computing instead
        if (!renderer.extensions.has('KHR_parallel_shader_compile')) { warmed = true; info.shadersReadyMs = Math.round(performance.now()); return; }
        const warm = new Scene();
        new Set(jobs.map(j => j.mat)).forEach(mat => warm.add(new Mesh(quad.geometry, mat)));
        const doneWarm = () => { if (!warmed) info.shadersReadyMs = Math.round(performance.now()); warmed = true; };
        Promise.all([renderer.compileAsync(warm, bakeCam), renderer.compileAsync(scene, camera)]).then(doneWarm, doneWarm);
        setTimeout(doneWarm, 4000);
    };

    // only one frame is ever waiting: a hidden tab keeps the one it had, and coming back asks for another
    let frame = 0;
    const nextFrame = () => { cancelAnimationFrame(frame); frame = requestAnimationFrame(loop); };
    const loop = (now) => {
        if (!running) return;
        info.quality = quality; info.pixelRatio = Math.round(pixelRatio * 100) / 100;
        draw(now);
        if (!firstFrame) {
            firstFrame = true;
            canvas.classList.add('ready');
            info.firstFrameMs = Math.round(now);
            info.state = 'computing surfaces';
            if (!warmed) warmUp();
        } else if (warmed && strips.length) {
            bakeStrip(strips.shift());
        }
        if (!ready && warmed && !strips.length) {
            ready = true;
            readyAt = now;
            window.OGX_SCENE_READY = true;
            info.readyAtMs = Math.round(now);
            info.state = fixedTime !== null ? 'still picture (test clock)' : still ? 'running, camera fixed (reduce motion is on)' : 'running';
            if (fixedTime !== null) {
                draw(now);
                window.OGX_SCENE_DRAW = (time, x, y) => { opts.time = time; aim.set(x || 0, y || 0); draw(performance.now()); };
                running = false;
                return;
            }
        }
        // weak GPU: once a second during the first 20 seconds (after a short warm-up), compare the average frame time. Above 24 ms the
        // resolution steps down; if it is still above 60 ms at the lowest step, the scene stays a still picture.
        if (ready && now - readyAt > 1500 && now - readyAt < 20000) {           // the first frames warm up
            if (!loop.mark) { loop.mark = now; loop.n = 0; }
            loop.n++;
            if (now - loop.mark >= 1000) {
                const avg = (now - loop.mark) / loop.n;
                if (avg > 24 && quality > .5) {
                    quality = Math.max(.5, quality * .75);
                    layout();
                } else if (avg > 60) {
                    running = false;
                    info.state = 'still picture (too slow: ' + Math.round(avg) + ' ms a frame)';
                    return;
                }
                loop.mark = now;
                loop.n = 0;
            }
        }
        if (!loop.fm || now - loop.fm > 1000) { if (loop.fm) info.frameMs = Math.round((now - loop.fm) / loop.fn * 10) / 10; loop.fm = now; loop.fn = 0; }
        loop.fn++;
        if (!document.hidden) nextFrame();
    };
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && running) { loop.mark = 0; nextFrame(); }
    });
    // phones resize the page when the address bar shows or hides; only a new width needs a new layout
    let lastWidth = innerWidth, resizeTimer = 0;
    addEventListener('resize', () => {
        if (phone && innerWidth === lastWidth) return;
        lastWidth = innerWidth;
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
            layout();
            if (ready && !running && !strips.length) draw(performance.now());   // keep the still frame
        }, 150);
    });
    canvas.addEventListener('webglcontextlost', (e) => { e.preventDefault(); running = false; info.state = 'graphics context lost'; canvas.classList.remove('ready'); });
    nextFrame();
}

// a rock: an icosphere pushed in and out by noise, stretched, with a few craters
function rockGeometry(seed, detail) {
    let g = new IcosahedronGeometry(1, detail);
    g.deleteAttribute('normal'); g.deleteAttribute('uv');
    g = mergeVertices(g);
    const r = mulberry(Math.floor(seed * 1000));
    const stretch = new Vector3(1, .62 + r() * .3, .55 + r() * .35);
    const craters = Array.from({ length: 5 }, () => ({ c: new Vector3(r() - .5, r() - .5, r() - .5).normalize(), s: .25 + r() * .35, d: .06 + r() * .1 }));
    const pos = g.attributes.position, col = new Float32Array(pos.count * 3), v = new Vector3();
    for (let i = 0; i < pos.count; i++) {
        v.fromBufferAttribute(pos, i).normalize();
        let d = 1 + .32 * (vfbm(v.x * 1.3 + seed, v.y * 1.3, v.z * 1.3, 3) - .5) * 2 + .06 * (vfbm(v.x * 6 + seed, v.y * 6, v.z * 6, 3) - .5) * 2;
        for (const c of craters) {
            const k = v.distanceTo(c.c) / c.s;
            if (k < 1.25) d -= c.d * (k < 1 ? 1 - k * k : 0) - c.d * .35 * Math.max(0, 1 - Math.abs(k - 1.05) * 6);
        }
        const shade = .78 + .3 * vfbm(v.x * 4 - seed, v.y * 4, v.z * 4, 2);
        col.set([shade, shade * .97, shade * .93], i * 3);
        pos.setXYZ(i, v.x * d * stretch.x, v.y * d * stretch.y, v.z * d * stretch.z);
    }
    g.setAttribute('color', new Float32BufferAttribute(col, 3));
    g.computeVertexNormals();
    return g;
}

// ?scene-debug: a small box with the scene's state, the graphics driver and timings
function showInfo(info, gl) {
    const ext = gl.getExtension('WEBGL_debug_renderer_info');
    if (ext) info.renderer = gl.getParameter(ext.UNMASKED_RENDERER_WEBGL);
    const box = document.createElement('pre');
    box.style.cssText = 'position:fixed;left:8px;bottom:8px;z-index:99;margin:0;padding:8px 10px;background:rgba(0,0,0,.8);color:#9fe870;font:12px/1.4 monospace;white-space:pre-wrap;max-width:46em;pointer-events:none';
    document.body.appendChild(box);
    const load = window.OGX_SCENE_LOADER || {};
    const tick = () => {
        box.textContent = Object.entries({ ...info, bundleRequestedAtMs: load.requestedAtMs }).map(([k, v]) => k + ': ' + v).join('\n');
    };
    tick();
    setInterval(tick, 500);
}

function wrap(v, half) {
    return ((v + half) % (2 * half) + 2 * half) % (2 * half) - half;
}

function mulberry(a) {
    return () => {
        a |= 0; a = a + 0x6D2B79F5 | 0;
        let t = Math.imul(a ^ a >>> 15, 1 | a);
        t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t;
        return ((t ^ t >>> 14) >>> 0) / 4294967296;
    };
}

function vhash(x, y, z) {
    let h = Math.imul(x | 0, 374761393) + Math.imul(y | 0, 668265263) + Math.imul(z | 0, 1442695041);
    h = Math.imul(h ^ (h >>> 13), 1274126177);
    return ((h ^ (h >>> 16)) >>> 0) / 4294967296;
}

function vnoise(x, y, z) {
    const xi = Math.floor(x), yi = Math.floor(y), zi = Math.floor(z);
    const f = (t) => t * t * (3 - 2 * t);
    const u = f(x - xi), w = f(y - yi), s = f(z - zi);
    const l = (a, b, t) => a + (b - a) * t;
    const c = (i, j, k) => vhash(xi + i, yi + j, zi + k);
    return l(l(l(c(0, 0, 0), c(1, 0, 0), u), l(c(0, 1, 0), c(1, 1, 0), u), w),
        l(l(c(0, 0, 1), c(1, 0, 1), u), l(c(0, 1, 1), c(1, 1, 1), u), w), s);
}

function vfbm(x, y, z, oct) {
    let a = .5, s = 0;
    for (let i = 0; i < oct; i++) { s += a * vnoise(x, y, z); x = x * 2.03 + 1.7; y = y * 2.03 + 9.2; z = z * 2.03 + 3.1; a *= .5; }
    return s / (1 - Math.pow(.5, oct));
}

start();
