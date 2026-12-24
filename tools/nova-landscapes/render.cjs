// Draws Nova's landscapes: node tools/nova-landscapes/render.cjs <output folder>. Needs Playwright's Chromium.
const { chromium } = require('playwright'), fs = require('fs'), path = require('path');
const names = ['forest', 'lake', 'north', 'orbit', 'snow'];
(async () => {
    const [out, only, w = '1920', h = '1200'] = process.argv.slice(2), frag = fs.readFileSync(path.join(__dirname, 'landscapes.frag'), 'utf8');
    const browser = await chromium.launch({ executablePath: process.env.CHROME, args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist'] });
    const page = await browser.newPage(); page.setDefaultTimeout(0);
    for (const [scene, name] of names.entries()) {
        if (only && only !== 'all' && only !== name) continue;
        await page.setContent(`<canvas width=${w} height=${h}></canvas>`);
        const data = await page.evaluate(async ([frag, scene]) => {
            const cv = document.querySelector('canvas'), gl = cv.getContext('webgl2', { preserveDrawingBuffer: true }), p = gl.createProgram();
            for (const [type, text] of [[gl.VERTEX_SHADER, '#version 300 es\nvoid main(){gl_Position=vec4(vec2(gl_VertexID%2,gl_VertexID/2)*4.-1.,0,1);}'], [gl.FRAGMENT_SHADER, frag]]) {
                const s = gl.createShader(type); gl.shaderSource(s, text); gl.compileShader(s); if (!gl.getShaderParameter(s, gl.COMPILE_STATUS)) throw new Error(gl.getShaderInfoLog(s)); gl.attachShader(p, s);
            }
            gl.linkProgram(p); gl.useProgram(p); gl.uniform2f(gl.getUniformLocation(p, 'size'), cv.width, cv.height); gl.uniform1i(gl.getUniformLocation(p, 'scene'), scene); gl.enable(gl.SCISSOR_TEST);
            // In tiles, so no single draw runs into the browser's time limit.
            for (let y = 0; y < cv.height; y += 80) for (let x = 0; x < cv.width; x += 160) { gl.scissor(x, y, 160, 80); gl.drawArrays(gl.TRIANGLES, 0, 3); gl.finish(); await new Promise(r => setTimeout(r)); }
            return cv.toDataURL('image/webp', .8).split(',')[1];
        }, [frag, scene]);
        fs.writeFileSync(path.join(out, name + '.webp'), Buffer.from(data, 'base64')); console.log(name);
    }
    await browser.close();
})();
