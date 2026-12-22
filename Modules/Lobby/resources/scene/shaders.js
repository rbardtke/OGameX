// GLSL for the Lobby background. The planet, moon and nebula surfaces are computed once at load into textures
// ("baking"), so every frame only samples them. Noise is evaluated on the unit sphere, so the textures have no
// seam and no pinched poles.

export const noiseLib = /* glsl */ `
float hash3(vec3 p){ p = fract(p*.3183099+.1); p *= 17.; return fract(p.x*p.y*p.z*(p.x+p.y+p.z)); }
vec3 hash33(vec3 p){ p = vec3(dot(p,vec3(127.1,311.7,74.7)), dot(p,vec3(269.5,183.3,246.1)), dot(p,vec3(113.5,271.9,124.6))); return fract(sin(p)*43758.5453); }
float noise(vec3 x){ vec3 i=floor(x), f=fract(x); f=f*f*(3.-2.*f);
  return mix(mix(mix(hash3(i),hash3(i+vec3(1,0,0)),f.x),mix(hash3(i+vec3(0,1,0)),hash3(i+vec3(1,1,0)),f.x),f.y),
             mix(mix(hash3(i+vec3(0,0,1)),hash3(i+vec3(1,0,1)),f.x),mix(hash3(i+vec3(0,1,1)),hash3(i+vec3(1,1,1)),f.x),f.y),f.z); }
/*OCTAVES*/
// cellular noise: distances to the nearest (f1) and second nearest (f2) feature point, and the id of the nearest cell
void voronoi(vec3 x, out float f1, out float f2, out vec3 id){
  vec3 p = floor(x), f = fract(x); f1 = 8.; f2 = 8.; id = vec3(0.);
  for (int k=-1;k<=1;k++) for (int j=-1;j<=1;j++) for (int i=-1;i<=1;i++) {
    vec3 b = vec3(float(i),float(j),float(k)); vec3 r = b + hash33(p+b) - f; float d = dot(r,r);
    if (d < f1) { f2 = f1; f1 = d; id = p+b; } else if (d < f2) { f2 = d; }
  }
  f1 = sqrt(f1); f2 = sqrt(f2);
}
`;

// fbm(p, N) and ridged(p, N) are rewritten to fixed-length versions (fbm4(p) ...). A loop with a variable
// length is unrolled to its maximum at every call, which made the shaders huge and slow to compile on
// Windows (Direct3D).
function octaves(src) {
    const used = new Set();
    let out = '', i = 0;
    const re = /\b(fbm|ridged)\(/g;
    let m;
    while ((m = re.exec(src))) {
        let depth = 1, j = re.lastIndex;
        for (; j < src.length && depth; j++) { if (src[j] === '(') depth++; else if (src[j] === ')') depth--; }
        const inner = src.slice(re.lastIndex, j - 1);
        const comma = inner.lastIndexOf(',');
        const n = inner.slice(comma + 1).trim();
        if (!/^\d$/.test(n)) continue;
        used.add(m[1] + n);
        out += src.slice(i, m.index) + m[1] + n + '(' + inner.slice(0, comma) + ')';
        i = j;
        re.lastIndex = j;
    }
    out += src.slice(i);
    const defs = [...used].sort().map(f => {
        const ridge = f.startsWith('ridged'), n = f.replace(/\D/g, '');
        const term = ridge ? '(1.-abs(noise(p)*2.-1.))' : 'noise(p)';
        const step = ridge ? 'p=p*2.07+vec3(3.1,1.3,7.7);' : 'p=p*2.03+vec3(1.7,9.2,3.1);';
        return `float ${f}(vec3 p){ float a=.5, s=0.; for(int i=0;i<${n};i++){ s+=a*${term}; ${step} a*=.5; } return s; }`;
    }).join('\n');
    return out.replace('/*OCTAVES*/', defs);
}

// Full-screen quad used for baking: uv covers the target, mapped to the sphere like THREE.SphereGeometry's uvs.
export const bakeVertex = /* glsl */ `
varying vec2 vUv;
void main(){ vUv = uv; gl_Position = vec4(position.xy, 0., 1.); }
`;

const sphereDir = /* glsl */ `
vec3 sphereDir(vec2 uv){
  float phi = uv.x * 6.28318530718, theta = (1. - uv.y) * 3.14159265359;
  return vec3(-cos(phi)*sin(theta), cos(theta), sin(phi)*sin(theta));
}
`;

// Lava world. mode 0: albedo (rgb) + height (a), stored as half floats; 1: lava emission (rgb) + lake mask (a).
// The relief is lit from the height while drawing, so no separate normal map has to be computed.
export const planetBake = octaves(/* glsl */ `
uniform int mode;
varying vec2 vUv;
${noiseLib}
${sphereDir}
const vec3 LAKE = vec3(-0.36, 0.42, 0.83);

struct Surf { float h; vec3 alb; float lake; vec3 emis; };

vec3 lavaCol(float k){ return mix(mix(vec3(.45,.03,.01), vec3(1.,.32,.04), smoothstep(0.,.5,k)), vec3(1.,.82,.36), smoothstep(.5,1.,k)); }

Surf surf(vec3 p){
  Surf s;
  // large crust plates, warped so they are not a honeycomb
  vec3 w = p*2.6 + 1.25*vec3(fbm(p*1.6,4), fbm(p*1.6+4.1,4), fbm(p*1.6+8.3,4));
  float f1, f2; vec3 id; voronoi(w, f1, f2, id);
  float edge = f2 - f1;
  float widthN = fbm(p*3.3+id*.13, 3);
  float cw = mix(.015, .16, widthN*widthN*1.6);                  // crack width varies along the crack
  float crack = 1. - smoothstep(cw*.35, cw, edge);
  // smaller fractures inside the plates
  vec3 w2 = p*7.5 + .45*vec3(fbm(p*5.,3), fbm(p*5.+2.,3), fbm(p*5.+6.,3));
  float g1, g2; vec3 gid; voronoi(w2, g1, g2, gid);
  float sub = (1. - smoothstep(.0, .05, g2-g1)) * smoothstep(.06, .25, edge) * smoothstep(.42, .6, fbm(p*3.1+7.,3));
  // a molten region where the crust broke up
  float flow = smoothstep(.62, .74, fbm(p*1.15+vec3(5.,1.,3.), 5));
  // crater lake with a hot rim
  float ld = acos(clamp(dot(p, LAKE), -1., 1.));
  ld += .03*(fbm(p*9.,3)-.5);
  float lake = smoothstep(.2, .185, ld);
  float rim = smoothstep(.24, .205, ld) * (1. - lake);
  crack *= smoothstep(.17, .23, ld); sub *= smoothstep(.17, .26, ld); flow *= smoothstep(.2, .32, ld);

  float plate = smoothstep(0., .3, edge);                         // pillow shape of every plate
  float detail = fbm(p*22.+id, 5);
  float rough = ridged(p*48., 4);
  s.h = plate*.6 + detail*.3 + rough*.12 - crack*.5 - sub*.15 - flow*.35 + rim*.2;
  s.h = mix(s.h, -.2 + .03*fbm(p*25.,3), lake);

  vec3 basalt = mix(vec3(.018,.016,.016), vec3(.075,.062,.056), detail);
  basalt = mix(basalt, vec3(.11,.09,.075), smoothstep(.55,.8,rough)*.6);
  basalt *= .75 + .5*hash3(id);                                   // every plate a slightly different shade
  vec3 scorch = vec3(.09,.025,.01);                                // reddish crust next to the lava
  basalt = mix(basalt, scorch, (1.-smoothstep(cw, cw*2.6, edge))*.8);
  vec3 lakeCol = mix(vec3(.0,.09,.11), vec3(.02,.32,.33), fbm(p*14.,4)) * (1. - .5*smoothstep(.14,.19,ld));
  s.alb = mix(basalt, vec3(.02,.01,.008), max(crack, flow*.7));
  s.alb = mix(s.alb, lakeCol, lake);
  s.lake = lake;

  float hot = smoothstep(.28, .62, fbm(p*2.4+id*.05+9., 3));              // some cracks have cooled down
  float core = 1. - smoothstep(0., cw*.45, edge);                          // hottest in the middle of a crack
  core *= smoothstep(.17, .23, ld);
  float k = (crack*.5 + core*.5)*(.15+.85*hot)*(.6+.4*fbm(p*30.,3)) + sub*.4*hot*fbm(p*18.,2);
  float molten = flow * (.35 + .65*smoothstep(.3,.7,fbm(p*6.+3.,4)));
  k = max(k, molten);
  k = max(k, rim*rim*(.35+.4*fbm(p*20.,3)));
  s.emis = lavaCol(clamp(k,0.,1.)) * k;
  s.emis = mix(s.emis, s.emis*vec3(1.,.55,.9), rim*.6);                   // a magenta tint at the lake rim
  s.emis += vec3(.0,.5,.45) * lake * .06 * fbm(p*20.,3);               // the lake glows faintly
  return s;
}

void main(){
  Surf s = surf(sphereDir(vUv));
  if (mode == 0) gl_FragColor = vec4(s.alb, s.h);
  else gl_FragColor = vec4(sqrt(min(s.emis, vec3(1.))), s.lake);   // sqrt keeps dark tones precise in 8 bits
}
`);

export const moonBake = octaves(/* glsl */ `
uniform int mode;
varying vec2 vUv;
${noiseLib}
${sphereDir}
void main(){
  vec3 p = sphereDir(vUv);
  float h = fbm(p*3.,5)*.5;
  float c = 0.;
  for (int i = 0; i < 3; i++) {
    float sc = 3. + float(i)*4.;
    float f1, f2; vec3 id; voronoi(p*sc + float(i)*7., f1, f2, id);
    float r = .25 + .2*hash3(id);
    float bowl = smoothstep(r, r*.6, f1);
    float lip = smoothstep(r*.75, r, f1) * smoothstep(r*1.35, r, f1);
    c += (lip*.35 - bowl*.5) * step(.45, hash3(id+3.)) / (1. + float(i)*.6);
  }
  h += c;
  vec3 alb = mix(vec3(.16,.15,.145), vec3(.32,.3,.28), fbm(p*6.+3.,4));
  alb *= 1. - .35*smoothstep(.55,.62,fbm(p*2.2,4));               // dark maria
  alb *= 1. + c*.4;
  gl_FragColor = vec4(sqrt(alb), clamp(h*.6+.5, 0., 1.));
}
`);

// Nebula and dust on the sky sphere: colour (rgb).
export const skyBake = octaves(/* glsl */ `
varying vec2 vUv;
${noiseLib}
${sphereDir}
void main(){
  vec3 p = sphereDir(vUv);
  vec3 q = p*2. + .8*vec3(fbm(p*2.,4), fbm(p*2.+5.,4), fbm(p*2.+9.,4));
  float n1 = fbm(q*1.5, 6), n2 = fbm(q*2.8+3., 6), dust = fbm(q*4.+11., 5);
  float band = exp(-pow(dot(p, normalize(vec3(.35,.8,-.48)))*2.4, 2.));   // a broad band across the sky
  vec3 c = vec3(.30,.07,.34) * smoothstep(.45, .85, n1) * (.35+band);
  c += vec3(.05,.12,.34) * smoothstep(.5, .9, n2) * (.25+band*.8);
  c += vec3(.5,.16,.06) * smoothstep(.62, .95, n1*n2*1.9) * band;
  c *= 1. - .85*smoothstep(.45, .7, dust) * band;                   // dark dust lanes
  c *= .32;
  gl_FragColor = vec4(sqrt(c), 1.);
}
`);

export const planetVertex = /* glsl */ `
varying vec2 vUv; varying vec3 vPosW; varying vec3 vNormW; varying vec3 vObjN;
void main(){
  vUv = uv; vObjN = normal;
  vec4 w = modelMatrix * vec4(position, 1.);
  vPosW = w.xyz; vNormW = normalize(mat3(modelMatrix) * normal);
  gl_Position = projectionMatrix * viewMatrix * w;
}
`;

export const planetFragment = /* glsl */ `
uniform sampler2D albedoMap, emisMap; uniform vec2 texel; uniform vec3 sunDir, sunCol; uniform float time, glow; uniform mat3 objRot;
varying vec2 vUv; varying vec3 vPosW; varying vec3 vNormW; varying vec3 vObjN;
float h1(vec3 p){ p = fract(p*.3183099+.1); p *= 17.; return fract(p.x*p.y*p.z*(p.x+p.y+p.z)); }
void main(){
  vec4 a = texture2D(albedoMap, vUv); vec4 e = texture2D(emisMap, vUv);
  vec3 alb = a.rgb; vec3 emis = e.rgb*e.rgb; float lake = e.a;
  // relief from the height map: slope along the sphere's u (east) and v (north) directions
  vec3 n0 = normalize(vObjN);
  float sx = max(length(n0.xz), .03);
  vec3 tu = vec3(n0.z, 0., -n0.x) / sx, tv = cross(n0, tu);
  float du = (texture2D(albedoMap, vUv + vec2(texel.x, 0.)).a - a.a) / (6.28318*texel.x*sx);
  float dv = (texture2D(albedoMap, vUv + vec2(0., texel.y)).a - a.a) / (3.14159*texel.y);
  vec3 n = normalize(objRot * normalize(n0 - .011*(du*tu + dv*tv)));
  vec3 v = normalize(cameraPosition - vPosW);
  float ndl = dot(n, sunDir);
  float diff = smoothstep(-.2, 1., ndl);
  float rough = mix(.92, .55, lake);
  vec3 h = normalize(sunDir + v);
  float shine = pow(max(dot(n, h), 0.), mix(12., 90., 1.-rough)) * (1.-rough) * 1.6 * step(0., ndl);
  vec3 col = alb * (sunCol*diff*2.2 + vec3(.012,.014,.02));
  col += sunCol * shine * .6;
  float ph = h1(floor(n0*9.));
  float flick = .86 + .14*sin(time*(.6+ph*1.4) + ph*40.);
  float night = 1. + .6*smoothstep(.1, -.4, dot(vNormW, sunDir));    // lava reads brighter on the night side
  col += emis * glow * flick * night;
  float rim = pow(1. - max(dot(vNormW, v), 0.), 5.);
  col += vec3(1.,.32,.08) * rim * .18;
  gl_FragColor = vec4(col, 1.);
}
`;

export const atmoFragment = /* glsl */ `
uniform vec3 sunDir; varying vec3 vPosW; varying vec3 vNormW;
void main(){
  // drawn on the inside of a slightly larger sphere: strongest at the planet's edge, fading out into space
  vec3 v = normalize(cameraPosition - vPosW);
  float k = clamp(-dot(vNormW, v) / .3, 0., 1.);
  float f = pow(k, 2.2) * (1. - smoothstep(.85, 1., k)*.6);
  float lit = .4 + .6*smoothstep(-.4, .5, dot(vNormW, sunDir));
  vec3 c = mix(vec3(1.,.24,.05), vec3(1.,.58,.3), lit) * f * lit * .75;
  gl_FragColor = vec4(c, 1.);
}
`;

export const starsVertex = /* glsl */ `
attribute float size; attribute vec3 tint; attribute float phase;
uniform float time, pr; varying vec3 vTint; varying float vTw;
void main(){
  vTint = tint;
  vTw = .65 + .35*sin(time*(.7 + phase*2.5) + phase*50.);
  vec4 mv = modelViewMatrix * vec4(position, 1.);
  gl_PointSize = size * pr;
  gl_Position = projectionMatrix * mv;
}
`;

export const starsFragment = /* glsl */ `
varying vec3 vTint; varying float vTw;
void main(){
  vec2 c = gl_PointCoord - .5; float d = length(c);
  float core = smoothstep(.5, .0, d);
  gl_FragColor = vec4(vTint * core*core * vTw, 1.);
}
`;

export const skyFragment = /* glsl */ `
uniform sampler2D map; varying vec2 vUv;
void main(){ vec3 c = texture2D(map, vUv).rgb; gl_FragColor = vec4(c*c, 1.); }
`;

export const simpleVertex = /* glsl */ `
varying vec2 vUv; varying vec3 vPosW; varying vec3 vNormW;
void main(){ vUv = uv; vec4 w = modelMatrix*vec4(position,1.); vPosW = w.xyz; vNormW = normalize(mat3(modelMatrix)*normal); gl_Position = projectionMatrix*viewMatrix*w; }
`;

// soft halo around the sun, drawn on a camera-facing quad
export const haloFragment = /* glsl */ `
varying vec2 vUv;
void main(){
  float d = length(vUv - .5) * 2.;
  float g = exp(-d*d*14.)*.55 + exp(-d*4.)*.08;
  gl_FragColor = vec4(vec3(1.,.82,.6) * g, 1.);
}
`;

// final touch before tone mapping: vignette and a little film grain
export const gradeShader = {
  uniforms: { tDiffuse: { value: null }, time: { value: 0 } },
  vertexShader: /* glsl */ `varying vec2 vUv; void main(){ vUv = uv; gl_Position = projectionMatrix*modelViewMatrix*vec4(position,1.); }`,
  fragmentShader: /* glsl */ `
uniform sampler2D tDiffuse; uniform float time; varying vec2 vUv;
float h(vec2 p){ p = fract(p*vec2(123.34,456.21)); p += dot(p, p+45.32); return fract(p.x*p.y); }
void main(){
  vec4 c = texture2D(tDiffuse, vUv);
  vec2 q = vUv - .5;
  c.rgb *= 1. - .55*pow(length(q*vec2(1.,1.25)), 2.2);
  c.rgb += (h(gl_FragCoord.xy + fract(time)*100.) - .5) * .006;
  gl_FragColor = c;
}`,
};
