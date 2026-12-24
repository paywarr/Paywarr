#version 300 es
// The landscapes of the Nova design, computed from noise. No photograph, model or outside picture is used.
// scene: 0 forest at dawn, 1 lake, 2 northern lights, 3 above the earth, 4 snow field.
precision highp float;
uniform vec2 size; uniform int scene; out vec4 color;

float hash(vec2 p) { vec3 k = fract(p.xyx * .1031); k += dot(k, k.yzx + 33.33); return fract((k.x + k.y) * k.z); }
vec3 noised(vec2 p) { // value and slope
    vec2 i = floor(p), f = fract(p), u = f * f * f * (f * (f * 6. - 15.) + 10.), du = 30. * f * f * (f * (f - 2.) + 1.);
    float a = hash(i), b = hash(i + vec2(1, 0)), c = hash(i + vec2(0, 1)), d = hash(i + vec2(1, 1)), k = a - b - c + d;
    return vec3(a + (b - a) * u.x + (c - a) * u.y + k * u.x * u.y, du * (vec2(b - a, c - a) + k * u.yx));
}
float noise(vec2 p) { return noised(p).x; }
const mat2 turn = mat2(.8, .6, -.6, .8);
float fbm(vec2 p, int n) { float s = 0., a = .5; for (int i = 0; i < n; i++) { s += a * noise(p); p = turn * p * 2.03; a *= .5; } return s; }

/* mountains around flat ground */
float ground(vec2 p, int n) {
    vec2 q = p * .078 + vec2(float(scene) * 7.3 + 2.1, 3.7), d = vec2(0); float s = 0., a = 1.;
    for (int i = 0; i < n; i++) { vec3 k = noised(q); d += k.yz; s += a * k.x / (1. + .9 * dot(d, d)); a *= .5; q = turn * q * 2.; }
    float away = scene == 4 ? smoothstep(30., 46., p.y) : smoothstep(15., 34., p.y + 5. * noise(p * .09));
    return (s - .30) * (scene == 4 ? 6.4 : scene == 2 ? 7.4 : 9.4) * away - .35 * (1. - away);
}
vec3 sun() { return normalize(scene == 1 ? vec3(.75, .2, .35) : scene == 2 ? vec3(-.4, .5, .3) : vec3(.62, .09, .7)); }
float clouds(vec3 d, float s) { vec2 p = d.xz / (d.y + .12) * vec2(.55, 1.5) * s; return smoothstep(.42, .86, fbm(p + vec2(3.1, 8.2), 6)) * smoothstep(.02, .22, d.y); }
vec3 aurora(vec3 d) { // two curtains: a bright lower edge, and rays that fade upwards
    float x = d.x / d.z, y = d.y / d.z; vec3 sum = vec3(0);
    for (int i = 0; i < 3; i++) {
        float k = float(i), edge = .30 + .10 * k + .10 * sin(x * (2.1 + k * .7) + k * 2.4 + .8) + .05 * sin(x * 5.3 + k) + .24 * x * (k == 1. ? -1. : 1.), a = y - edge;
        float ray = .30 + .70 * pow(fbm(vec2(x * (15. + 5. * k) + 3. * edge, k * 7.), 4) * 1.5, 2.2), tall = .16 + .20 * noise(vec2(x * 3. + k * 9., 4.));
        float glow = a < 0. ? exp(a * 34.) : exp(-a / tall); sum += mix(vec3(.10, .92, .62), vec3(.22, .36, .92), smoothstep(0., .42, a)) * glow * ray * (.52 - .13 * k);
    }
    return sum + vec3(.02, .20, .18) * exp(-abs(y - .3) * 4.);
}
vec3 sky(vec3 d) {
    float y = max(d.y, 0.), s = max(dot(d, sun()), 0.); vec3 c;
    if (scene == 2) {
        c = mix(vec3(.05, .20, .34), vec3(.015, .045, .13), smoothstep(0., .55, y)) + aurora(d);
        vec2 g = d.xy / d.z * 210.; float h = hash(floor(g)); c += step(.9945, h) * smoothstep(.45, .0, length(fract(g) - .5)) * (.35 + .65 * hash(floor(g) + 9.)) * smoothstep(.05, .3, y);
        return c;
    }
    if (scene == 1) { c = mix(vec3(.74, .76, .90), vec3(.17, .33, .66), smoothstep(0., .52, y)); c += vec3(.55, .30, .20) * pow(s, 5.) * .55; c = mix(c, vec3(.95, .80, .84), clouds(d, 1.) * .6); return c; }
    c = mix(vec3(.93, .70, .64), vec3(.36, .47, .78), smoothstep(0., .34, y)); c = mix(c, vec3(.19, .31, .62), smoothstep(.25, .8, y));
    c += vec3(1., .62, .36) * (pow(s, 6.) * .32 + pow(s, 60.) * .35); return mix(c, vec3(1., .80, .77), clouds(d, .9) * .72);
}
float march(vec3 o, vec3 d, float far, int n) {
    float t = .5; for (int i = 0; i < n; i++) { vec3 p = o + d * t; float h = p.y - ground(p.xz, 7); if (h < .0012 * t) return t; if (t > far || p.y > 14.) return -1.; t += max(h * .24, .0022 * t); } return -1.;
}
vec3 rock(vec3 p, vec3 d, float t) {
    float e = .0011 * t + .004; vec2 q = p.xz; float h = ground(q, 13);
    vec3 n = normalize(vec3(h - ground(q + vec2(e, 0), 13), e, h - ground(q + vec2(0, e), 13)));
    float light = max(dot(n, sun()), 0.), shade = 1., s = .2; for (int i = 0; i < 26; i++) { vec3 r = p + sun() * s; float k = r.y - ground(r.xz, 6); shade = min(shade, 9. * k / s); s += clamp(k * .6, .06, 1.2); }
    shade = clamp(shade, 0., 1.);
    float grain = fbm(q * 5., 5), snow = smoothstep(.40, .64, n.y + .28 * (grain - .5) + .035 * p.y); vec3 stone = mix(vec3(.13, .14, .19), vec3(.27, .25, .30), grain);
    vec3 warm = scene == 1 ? vec3(1.25, .92, .82) : scene == 2 ? vec3(.10, .42, .40) : vec3(1.5, .84, .60), air = scene == 2 ? vec3(.05, .13, .22) : scene == 1 ? vec3(.36, .45, .70) : vec3(.42, .42, .68);
    vec3 base = mix(stone, vec3(.86, .89, .97), snow), c = base * (warm * light * shade * 1.05 + air * (.62 + .38 * n.y));
    vec3 far = scene == 2 ? vec3(.045, .17, .27) : scene == 1 ? vec3(.62, .68, .87) : vec3(.80, .62, .66);
    float mist = 1. - exp(-pow(t * (scene == 4 ? .0135 : .0175), 1.7)); mist = max(mist, exp(-p.y * (scene == 4 ? 2.6 : 1.5)) * (scene == 2 ? .55 : .78) * smoothstep(8., 26., t));
    return mix(c, far, clamp(mist, 0., 1.));
}
vec3 land(vec2 u) {
    vec3 o = vec3(0, scene == 4 ? 2.3 : 1.25, 0), d = normalize(vec3(u.x, u.y + (scene == 4 ? -.02 : scene == 2 ? .17 : .05), 1.25));
    float t = march(o, d, 95., 900), w = d.y < 0. ? -o.y / d.y : 1e6;
    if (t > 0. && t < w) return rock(o + d * t, d, t);
    if (w > 95.) return sky(d);
    vec3 p = o + d * w;
    if (scene == 4) { // wind-blown snow
        vec2 q = p.xz * vec2(.34, .9); q.y += .8 * fbm(q * .5, 4); float e = .10 + .012 * w, a = fbm(q, 5), b = fbm(q + vec2(e, 0), 5), c = fbm(q + vec2(0, e), 5);
        vec3 n = normalize(vec3((a - b) * .62, e, (a - c) * .62)); float l = max(dot(n, normalize(sun() + vec3(0, .06, 0))), 0.);
        vec3 k = mix(vec3(.30, .37, .66), vec3(1.05, .80, .74), smoothstep(-.06, .46, l)) * (.72 + .36 * a) + vec3(1., .72, .5) * pow(max(dot(reflect(d, n), sun()), 0.), 14.) * .22;
        return mix(k, vec3(.82, .66, .72), 1. - exp(-pow(w * .021, 1.8)));
    }
    float r = .05 / (1. + w * .03); vec2 q = p.xz * vec2(.55, 2.6); vec3 n = normalize(vec3((fbm(q, 4) - .47) * r, 1., (fbm(q + 7., 4) - .47) * r * 2.6)), m = reflect(d, n); m.y = max(m.y, .004);
    float s = march(p, m, 90., 500); vec3 c = s > 0. ? rock(p + m * s, m, s + w) : sky(m);
    float f = .30 + .70 * pow(1. - max(-d.y, 0.), 5.); c = mix(scene == 2 ? vec3(.010, .045, .085) : vec3(.10, .18, .34), c, f);
    return mix(c, scene == 2 ? vec3(.045, .17, .27) : vec3(.66, .71, .88), .55 * smoothstep(9., 30., w));
}

/* ridges of conifers, one behind the other */
float trees(float x, float s, float seed) {
    float top = 0.; for (int k = -1; k <= 1; k++) for (int j = 0; j < 2; j++) {
        float o = float(j) * .5, i = floor(x * s + o) + float(k), r = hash(vec2(i, seed + o)), c = (i + .5 - o + (r - .5) * .7) / s, h = (.55 + 1.05 * r * r) / s * 2.7, w = h * .155, dx = abs(x - c) / w;
        float y = 1. - pow(dx, .82); if (y > 0.) { float side = sign(x - c), n = 9. + 5. * r; y -= (.10 + .05 * hash(vec2(floor(y * n), i + side))) * fract(y * n + side * .2) * (1.05 - y); top = max(top, h * y); }
    } return top;
}
vec3 forest(vec2 u) {
    vec2 s = vec2(.42, .13); float g = length((u - s) * vec2(.8, 1.)); vec3 c = mix(vec3(.93, .82, .80), vec3(.33, .49, .78), smoothstep(-.02, .62, u.y - .12 * u.x));
    c = mix(c, vec3(.98, .86, .82), smoothstep(.44, .8, fbm(vec2(u.x * 1.6 + 2., u.y * 6.5 + u.x * .6), 7)) * .62 * smoothstep(.05, .3, u.y)); c += vec3(1., .78, .52) * (exp(-g * 3.4) * .34 + exp(-g * g * 120.) * .42);
    for (int i = 0; i < 8; i++) {
        float k = float(i) / 7., z = 1.1 + k * 1.5, base = .125 - .56 * pow(k, 1.12) + (.17 - .05 * k) * (fbm(vec2(u.x * z + float(i) * 5.7, 1.3), 4) - .47) * 2.1, x = u.x + float(i) * 3.17;
        float h = base + (i < 1 ? .006 * noise(vec2(x * 60., 2.)) : trees(x, mix(130., 19., pow(k, .8)), float(i)));
        vec3 near = mix(vec3(.66, .66, .82), vec3(.055, .085, .17), pow(k, .72)), fog = mix(vec3(.87, .78, .82), vec3(.40, .45, .64), k);
        near += vec3(.55, .32, .16) * exp(-abs(u.x - s.x) * 2.4) * .34 * (1. - k); float in_ = smoothstep(0., .0016, h - u.y), low = smoothstep(.0, .26 + .1 * k, base - u.y + .02 + .07 * fbm(vec2(u.x * 3. + float(i), u.y * 5.), 4));
        c = mix(c, mix(near, fog, low * (.86 - .42 * k)), in_);
    } return c;
}

/* the edge of a planet at dawn */
vec3 orbit(vec2 u) {
    vec2 m = vec2(-.12, -2.42); float R = 2.36, r = length(u - m); vec3 c = mix(vec3(.030, .045, .14), vec3(.055, .085, .25), smoothstep(.7, -.2, u.y)) + vec3(.10, .08, .26) * pow(fbm(u * 1.5 + 3., 5), 3.) * 1.5;
    vec2 g = (u + 5.) * 74.; float h = hash(floor(g)); c += step(.978, h) * smoothstep(.30 * hash(floor(g) + 3.) + .06, 0., length(fract(g) - .5)) * (.3 + .7 * hash(floor(g) + 5.));
    float lit = smoothstep(-1.1, .75, u.x + .25 * u.y), a = r - R;
    if (a < 0.) {
        vec3 n = vec3((u - m) / R, 0); n.z = sqrt(max(1. - dot(n.xy, n.xy), 0.)); vec2 p = vec2(atan(n.x, n.z + .25), n.y / (n.z + .32)) * vec2(3.2, 1.35); p += .30 * vec2(fbm(p * 1.7, 4), fbm(p * 1.7 + 9., 4));
        float land = smoothstep(.50, .56, fbm(p * 1.35 + 21., 7)), cl = smoothstep(.45, .78, fbm(p * vec2(1.7, 2.9) + 1.5 * fbm(p * 1.4, 4), 8));
        vec3 sea = mix(vec3(.035, .13, .34), vec3(.13, .40, .74), smoothstep(.16, 0., -a)), k = mix(sea, vec3(.20, .29, .34), land * .7); k = mix(k, vec3(.93, .96, 1.), cl * .86); k *= .07 + 1.06 * lit;
        float town = land * (1. - cl) * step(.80, hash(floor(p * 150.))) * smoothstep(.55, .75, fbm(p * 8., 4)); k += vec3(1., .72, .38) * town * (1. - lit) * 1.3;
        k += vec3(.32, .62, 1.) * exp(a * 13.) * (.16 + .95 * lit); return k;
    }
    return c + vec3(.30, .62, 1.) * exp(-a * 20.) * (.10 + 1.1 * lit) + vec3(1., .80, .60) * exp(-a * 34.) * pow(lit, 5.) * .75;
}
void main() {
    vec3 c = vec3(0); for (int i = 0; i < 4; i++) { vec2 o = vec2(i & 1, i >> 1) * .5 - .25, u = (gl_FragCoord.xy + o - .5 * size) / size.y; c += scene == 0 ? forest(u) : scene == 3 ? orbit(u) : land(u); }
    c /= 4.; c = c / (1. + .16 * c) * 1.10; c = mix(vec3(dot(c, vec3(.3, .59, .11))), c, 1.06); color = vec4(c + (hash(gl_FragCoord.xy) - .5) / 400., 1);
}
