// 3D background: one fragment shader renders the scene (stars, nebula, sun, a rotating lava planet, an orbiting
// moon, drifting asteroids) with mouse parallax. No images, no libraries.
(function () {
  const canvas = document.getElementById('space');
  const gl = canvas.getContext('webgl', { antialias: false, alpha: false, powerPreference: 'low-power' });
  if (!gl) return;
  const vs = 'attribute vec2 p; void main(){ gl_Position = vec4(p, 0., 1.); }';
  const fs = `precision highp float;
uniform vec2 res; uniform float t; uniform vec2 mouse;
float hash(vec2 p){ p = fract(p*vec2(123.34, 456.21)); p += dot(p, p+45.32); return fract(p.x*p.y); }
float hash1(float n){ return fract(sin(n)*43758.5453); }
float hash3(vec3 p){ p = fract(p*.3183099+.1); p *= 17.; return fract(p.x*p.y*p.z*(p.x+p.y+p.z)); }
vec3 hash33(vec3 p){ p = vec3(dot(p,vec3(127.1,311.7,74.7)), dot(p,vec3(269.5,183.3,246.1)), dot(p,vec3(113.5,271.9,124.6))); return fract(sin(p)*43758.5453); }
float noise(vec3 x){ vec3 i=floor(x), f=fract(x); f=f*f*(3.-2.*f);
  return mix(mix(mix(hash3(i),hash3(i+vec3(1,0,0)),f.x),mix(hash3(i+vec3(0,1,0)),hash3(i+vec3(1,1,0)),f.x),f.y),
             mix(mix(hash3(i+vec3(0,0,1)),hash3(i+vec3(1,0,1)),f.x),mix(hash3(i+vec3(0,1,1)),hash3(i+vec3(1,1,1)),f.x),f.y),f.z); }
float fbm(vec3 p, int oct){ float a=.5, s=0.; for(int i=0;i<7;i++){ if(i>=oct) break; s+=a*noise(p); p=p*2.02+vec3(1.7,9.2,3.1); a*=.5; } return s; }
mat3 rotY(float a){ float c=cos(a), s=sin(a); return mat3(c,0.,-s, 0.,1.,0., s,0.,c); }
mat3 rotX(float a){ float c=cos(a), s=sin(a); return mat3(1.,0.,0., 0.,c,s, 0.,-s,c); }
// cellular noise: distance to the nearest and second nearest feature point, and the vector to the nearest
void voronoi(vec3 x, out float f1, out float f2, out vec3 rel){
  vec3 p = floor(x), f = fract(x); f1 = 8.; f2 = 8.; rel = vec3(0.);
  for (int k=-1;k<=1;k++) for (int j=-1;j<=1;j++) for (int i=-1;i<=1;i++) {
    vec3 b = vec3(float(i),float(j),float(k)); vec3 r = b + hash33(p+b) - f; float d = dot(r,r);
    if (d < f1) { f2 = f1; f1 = d; rel = r; } else if (d < f2) { f2 = d; }
  }
  f1 = sqrt(f1); f2 = sqrt(f2);
}
vec3 stars(vec2 uv, float scale, float dens, float size){
  vec2 g = uv*scale; vec2 id = floor(g); vec2 f = fract(g)-.5; vec3 c = vec3(0.);
  float r = hash(id); if (r > dens) return c;
  vec2 o = vec2(hash(id+3.1), hash(id+7.7))-.5; float d = length(f-o*.7);
  float tw = .65+.35*sin(t*(1.+r*3.)+r*40.);
  vec3 tint = mix(vec3(.65,.78,1.), vec3(1.,.82,.6), hash(id+1.3));
  c = tint * smoothstep(size, 0., d) * tw * (.4+.6*hash(id+5.));
  c += tint * .35 * smoothstep(size*6., 0., d) * step(.985, hash(id+9.));
  return c;
}
vec3 lava(float k){ return mix(mix(vec3(.55,.04,.02), vec3(1.,.38,.05), smoothstep(0.,.55,k)), vec3(1.,.86,.35), smoothstep(.55,1.,k)); }

// one asteroid: colour in rgb, coverage in a
vec4 asteroid(vec2 uv, float i, vec3 L, vec2 par, out float depth){
  float z = mix(.25, 1., hash1(i*7.13));                       // 0 far .. 1 near
  depth = z;
  float sp = mix(.012, .05, z) * (.7 + .6*hash1(i*3.7));
  float lane = (hash1(i*11.3) - .5) * 1.3;
  float s = fract(t*sp + hash1(i*5.1)) * 3.6 - 1.8;             // travel across the screen
  vec2 dir = normalize(vec2(-1., -.32 + .2*hash1(i*2.9)));
  vec2 pos = -dir*s + vec2(-dir.y, dir.x)*lane + par*z*1.8;
  float size = mix(.01, .065, z*z) * (.6 + .8*hash1(i*9.4));
  vec2 p = (uv - pos) / size;
  if (dot(p,p) > 2.) return vec4(0.);
  float spin = t*(.3 + hash1(i*4.2)) + i;
  p = mat2(cos(spin), sin(spin), -sin(spin), cos(spin)) * p;
  float ang = atan(p.y, p.x);
  float rad = .78 + .22*noise(vec3(cos(ang)*1.8, sin(ang)*1.8, i*3.)) + .06*noise(vec3(cos(ang)*6., sin(ang)*6., i));
  float l = length(p);
  if (l > rad) return vec4(0.);
  vec2 q = p / rad;
  vec3 n = normalize(vec3(q, sqrt(max(1.-dot(q,q), 0.))) + .35*(vec3(noise(vec3(p*3., i)), noise(vec3(p*3.+7., i)), 0.)-.5));
  float diff = max(dot(n, L), 0.);
  vec3 alb = mix(vec3(.16,.14,.13), vec3(.32,.28,.25), noise(vec3(p*5., i*2.))) * (.7+.3*z);
  vec3 c = alb * (.03 + 1.6*diff) + vec3(1.,.4,.1) * .05 * pow(1.-n.z, 2.);   // warm bounce light from the lava world
  return vec4(c, smoothstep(rad, rad-.08, l));
}

void main(){
  vec2 uv = (gl_FragCoord.xy - .5*res) / res.y;
  bool portrait = res.x < res.y;
  vec2 par = mouse * .045 + vec2(sin(t*.11), cos(t*.08)) * .006;   // mouse parallax plus a slow sway
  vec3 L = normalize(vec3(-.85, .45, .1));
  // ---- deep space
  vec3 col = vec3(.004, .005, .01);
  vec2 nuv = uv + par*.25;
  vec3 w = vec3(nuv*1.2, t*.004);
  float warp = fbm(w + fbm(w*1.7, 4), 5);
  float neb = smoothstep(.42, .95, warp);
  float dust = smoothstep(.5, .75, fbm(vec3(nuv*3.1, 7.), 5));
  col += mix(vec3(.02,.08,.12), vec3(.2,.05,.12), smoothstep(.3,.8,fbm(vec3(nuv*.8, 3.), 3))) * neb * (1.-.75*dust);
  col += vec3(.18,.08,.05) * pow(neb, 3.) * .6;
  col += stars(uv + par*.15 + vec2(t*.0006, 0.), 90., .09, .06);
  col += stars(uv + par*.4 + vec2(t*.0012, 0.), 45., .07, .07);
  col += stars(uv + par*.8 + vec2(t*.002, 0.), 22., .05, .055) * 1.3;
  vec2 sunp = portrait ? vec2(-.42, .62) : vec2(-res.x/res.y*.5 + .12, .46);
  sunp += par*.2;
  float sd = length(uv - sunp);
  col += vec3(1., .85, .62) * (.0025/(sd*sd+.0008)) * .5 + vec3(1.,.72,.45) * exp(-sd*3.) * .22 + vec3(.5,.65,1.) * exp(-sd*1.2) * .05;
  col += vec3(1., .85, .6) * exp(-abs(uv.y - sunp.y)*90.) * exp(-abs(uv.x - sunp.x)*2.2) * .18;

  // ---- asteroids behind the planet
  float dpt;
  for (int k = 0; k < 12; k++) {
    vec4 a = asteroid(uv, float(k), L, par, dpt);
    if (dpt < .62) col = mix(col, a.rgb, a.a);
  }

  // ---- lava planet
  vec2 pc = portrait ? vec2(.2, -.58) : vec2(res.x/res.y*.5 - .2, -.42);
  float pr = portrait ? .46 : .6;
  pc += par*.55;
  vec2 d = (uv - pc) / pr; float l2 = dot(d, d);
  vec3 pcol = vec3(0.); float pmask = 0.;
  float ra = t*.02;
  mat3 spin = rotX(.3) * rotY(ra);
  mat3 unspin = rotY(-ra) * rotX(-.3);
  if (l2 < 1.) {
    vec3 n = vec3(d, sqrt(1.-l2));
    vec3 q = spin * n;
    vec3 wq = q*4.2 + 1.1*vec3(fbm(q*2.2, 3), fbm(q*2.2+4.1, 3), fbm(q*2.2+8.3, 3));
    float f1, f2; vec3 rel; voronoi(wq, f1, f2, rel);
    float edge = f2 - f1;
    float cw = .05 + .07*noise(q*9.);                               // crack width varies along the crack
    float crack = 1. - smoothstep(cw*.25, cw, edge);
    float thin = 1. - smoothstep(.0, cw*.4, edge);
    float g1, g2; vec3 grel; voronoi(wq*2.6 + 7.3, g1, g2, grel);
    float subCrack = (1. - smoothstep(.0, .05, g2 - g1)) * smoothstep(.12, .3, edge);   // finer cracks inside plates
    // a big molten flow on one side
    float flowK = smoothstep(.76, .86, q.x*.55 + .5 + .3*(fbm(q*2.3, 4)-.5) - .15*q.y);
    float streak = fbm(vec3(q.x*2.5, q.y*14. + q.x*3., q.z*2.5) + vec3(0., t*.01, 0.), 4);
    // crater lake
    vec3 lakeC = rotX(.3) * rotY(.6) * normalize(vec3(-.42, .5, .76));
    float ld = acos(clamp(dot(q, lakeC), -1., 1.)) + .05*(fbm(q*6., 3)-.5);
    float lake = smoothstep(.21, .19, ld);
    float lrim = smoothstep(.27, .2, ld) * (1.-lake);
    // basalt plates bulge from their cell centre, rough on top
    float dome = clamp(1. - f1*1.15, 0., 1.);
    float pillow = smoothstep(.0, .35, edge);                       // plates sink towards their edges
    float rough = fbm(q*28., 4);
    vec3 plate = mix(vec3(.03,.06,.06), vec3(.13,.19,.17), dome*.6 + rough*.45);
    plate *= (.35 + .65*pillow) * (1. - .5*subCrack);
    vec3 tilt = unspin * (-rel) * 1.7;
    vec3 sn = normalize(n + tilt*(1.-crack)*(1.-flowK) + (vec3(noise(q*40.), noise(q*40.+3.), 0.)-.5)*.35);
    float diff = max(dot(sn, L), 0.);
    vec3 surf = plate * (.05 + 1.9*diff);
    surf += vec3(.5,.62,.58) * pow(max(dot(reflect(-L, sn), vec3(0,0,1)), 0.), 18.) * .18 * pillow * (1.-flowK);   // soft sheen on the domes
    // molten flow: bright streaks between darker cooled crust
    vec3 flowCol = lava(.35 + .65*streak) * (.6 + .6*streak);
    surf = mix(surf, flowCol, flowK * (.55 + .45*smoothstep(.35,.65,streak)));
    // glowing cracks (emissive, also on the night side)
    float glow = crack * (.55 + .45*sin(t*.8 + f1*20.)*.3);
    surf += lava(.4 + .6*thin) * glow * 1.7 * (1.-flowK*.7) + lava(.3) * subCrack * .45;
    // turquoise lake with a hot magenta/orange rim
    float ripple = fbm(q*30. + vec3(t*.05, 0., 0.), 3);
    vec3 lakeCol = mix(vec3(.0,.16,.18), vec3(.1,.7,.6), smoothstep(.2, .02, ld)) * (.3 + .9*max(dot(n, L), 0.)) * (.8 + .4*ripple);
    lakeCol += vec3(.3,1.,.85) * smoothstep(.12, .0, ld) * .15;
    lakeCol += vec3(.8,1.,.95) * pow(max(dot(reflect(-L, n), vec3(0,0,1)), 0.), 60.) * .6;
    surf = mix(surf, lakeCol, lake);
    surf += mix(vec3(1.,.35,.05), vec3(.85,.1,.45), smoothstep(.36, .44, ld)) * lrim * 1.3;
    // hot haze at the limb
    float rim = pow(1.-n.z, 3.);
    surf += vec3(1.,.4,.12) * rim * .35 + vec3(.55,.15,.45) * rim * .25 * smoothstep(-.3, .4, dot(n, L));
    pcol = surf; pmask = smoothstep(1., .992, l2);
  }
  float rr = sqrt(l2);
  if (rr >= .99) {
    float halo = exp(-(rr-1.)*16.);
    col += mix(vec3(.9,.3,.08), vec3(.6,.2,.5), smoothstep(-.3, .5, dot(normalize(vec3(d,.2)), L))) * halo * .45;
  }
  // ---- small moon
  float ma = t*.05 + 1.2;
  vec3 mpos = vec3(cos(ma)*2.3, .95 + sin(ma)*.3, sin(ma)*2.3);
  float mr = .075;
  vec2 md = (d - mpos.xy) / mr; float ml2 = dot(md, md);
  vec3 mcol = vec3(0.); float mmask = 0.;
  if (ml2 < 1.) {
    vec3 mn = vec3(md, sqrt(1.-ml2));
    vec3 malb = mix(vec3(.3,.28,.27), vec3(.5,.47,.44), fbm(mn*6.+3., 4)) * (1. - .35*smoothstep(.55,.62,fbm(mn*14.,4)));
    mcol = malb * (.02 + 1.8*max(dot(mn, L), 0.)) + vec3(1.,.35,.08)*.12*max(-mn.x, 0.);   // lava light from the planet side
    mmask = smoothstep(1., .96, ml2);
    if (mpos.z < 0. && l2 < 1.) mmask = 0.;
  }
  if (mpos.z < 0.) col = mix(col, mcol, mmask);
  col = mix(col, pcol, pmask);
  if (mpos.z >= 0.) col = mix(col, mcol, mmask);
  // ---- asteroids in front
  for (int k = 0; k < 12; k++) {
    vec4 a = asteroid(uv, float(k), L, par, dpt);
    if (dpt >= .62) col = mix(col, a.rgb, a.a);
  }
  col = col / (1. + col*.85);
  col *= 1. - .35*pow(length(uv*vec2(.8, 1.1)), 2.);
  col += (hash(gl_FragCoord.xy + t) - .5) * .012;
  gl_FragColor = vec4(pow(max(col, 0.), vec3(.92)), 1.);
}`;
  const sh = (type, src) => { const s = gl.createShader(type); gl.shaderSource(s, src); gl.compileShader(s); if (!gl.getShaderParameter(s, gl.COMPILE_STATUS)) { console.error(gl.getShaderInfoLog(s)); throw new Error('shader'); } return s; };
  const prog = gl.createProgram(); gl.attachShader(prog, sh(gl.VERTEX_SHADER, vs)); gl.attachShader(prog, sh(gl.FRAGMENT_SHADER, fs)); gl.linkProgram(prog); gl.useProgram(prog);
  gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer()); gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1,-1, 1,-1, -1,1, 1,1]), gl.STATIC_DRAW);
  const loc = gl.getAttribLocation(prog, 'p'); gl.enableVertexAttribArray(loc); gl.vertexAttribPointer(loc, 2, gl.FLOAT, false, 0, 0);
  const uRes = gl.getUniformLocation(prog, 'res'), uT = gl.getUniformLocation(prog, 't'), uM = gl.getUniformLocation(prog, 'mouse');
  const scale = Math.min(window.devicePixelRatio || 1, 1.5) * 0.7;
  const resize = () => { canvas.width = Math.round(innerWidth * scale); canvas.height = Math.round(innerHeight * scale); gl.viewport(0, 0, canvas.width, canvas.height); };
  addEventListener('resize', resize); resize();
  const target = [0, 0], cur = [0, 0];
  addEventListener('pointermove', e => { target[0] = e.clientX / innerWidth * 2 - 1; target[1] = -(e.clientY / innerHeight * 2 - 1); });
  addEventListener('deviceorientation', e => { if (e.gamma != null) { target[0] = Math.max(-1, Math.min(1, e.gamma / 30)); target[1] = Math.max(-1, Math.min(1, (e.beta - 45) / 30)); } });
  const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const start = performance.now() - 30000;
  const frame = (now) => {
    cur[0] += (target[0] - cur[0]) * .05; cur[1] += (target[1] - cur[1]) * .05;
    gl.uniform2f(uRes, canvas.width, canvas.height); gl.uniform1f(uT, (now - start) / 1000); gl.uniform2f(uM, cur[0], cur[1]);
    gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
    if (!still && !document.hidden) requestAnimationFrame(frame);
  };
  document.addEventListener('visibilitychange', () => { if (!document.hidden && !still) requestAnimationFrame(frame); });
  requestAnimationFrame(frame);
})();
