import type { createScene } from './scene';

type Device = Navigator & {
    deviceMemory?: number;
    connection?: { saveData?: boolean; effectiveType?: string };
};
// Some browsers still supply a CPU rasterizer despite the performance
// caveat flag. Keep this probe local and discard the string immediately.
function softwareOnly(gl: WebGL2RenderingContext) {
    const info = gl.getExtension('WEBGL_debug_renderer_info');
    return (
        info &&
        /SwiftShader|llvmpipe|softpipe|software rasterizer/i.test(
            gl.getParameter(info.UNMASKED_RENDERER_WEBGL),
        )
    );
}

export function play(canvas: HTMLCanvasElement, night: boolean) {
    const device = navigator as Device;
    const motion = matchMedia(
        '(prefers-reduced-motion: reduce), (forced-colors: active)',
    );
    if (
        device.connection?.saveData ||
        device.connection?.effectiveType?.includes('2g') ||
        !window.IntersectionObserver ||
        !window.ResizeObserver
    )
        return;

    let reduced = motion.matches,
        alive = true,
        visible = false,
        lost = false,
        pending = false,
        unavailable = false;
    let scene: ReturnType<typeof createScene> | undefined;
    let id = 0,
        start = 0,
        time = 0,
        x = 0,
        y = 0,
        slow = 0;
    const low =
        innerWidth < 760 ||
        (device.deviceMemory ?? 8) <= 4 ||
        navigator.hardwareConcurrency < 5;
    // Begin below the final drawing resolution until the GPU has
    // demonstrated that it can keep up. Never queue frames behind a busy GPU.
    let context: WebGL2RenderingContext | null = null;
    let fence: WebGLSync | null = null;
    let budget = low ? 640 : 960;
    let fast = 0;
    const ceiling = low ? 960 : 1920;
    const limit = low ? 1 : 1.5;
    function resize() {
        const w = canvas.clientWidth,
            h = canvas.clientHeight;
        if (w && h)
            scene?.resize(w, h, Math.min(limit, devicePixelRatio, budget / w));
    }
    function suspend() {
        cancelAnimationFrame(id);
        id = 0;
        start = 0;
    }
    function release() {
        suspend();
        canvas.removeAttribute('data-ready');
        if (fence) context?.deleteSync(fence);
        fence = null;
        scene?.dispose();
        scene = undefined;
    }
    function active() {
        return (
            alive &&
            visible &&
            !document.hidden &&
            !lost &&
            !reduced &&
            !unavailable
        );
    }
    function render(now: number) {
        id = 0;
        if (!scene || !active() || !context) return;
        if (fence) {
            if (
                context.clientWaitSync(fence, 0, 0) === context.TIMEOUT_EXPIRED
            ) {
                id = requestAnimationFrame(render);
                return;
            }
            context.deleteSync(fence);
            fence = null;
        }
        const delta = start ? now - start : 0;
        if (!start || delta >= (low ? 49 : 32)) {
            if (delta > 85) {
                fast = 0;
                if (++slow >= 3) {
                    if (budget <= 600 && delta > 240) {
                        unavailable = true;
                        release();
                        return;
                    }
                    budget = Math.max(560, Math.round(budget * 0.72));
                    slow = 0;
                    resize();
                }
            } else if (
                delta &&
                delta < 60 &&
                budget < ceiling &&
                ++fast === 24
            ) {
                budget = Math.min(ceiling, Math.round(budget * 1.5));
                fast = slow = 0;
                resize();
            }
            time += Math.min(delta, 100) / 1000;
            start = now;
            try {
                scene.draw(time, x, y);
                fence = context.fenceSync(
                    context.SYNC_GPU_COMMANDS_COMPLETE,
                    0,
                );
            } catch {
                unavailable = true;
                release();
                return;
            }
            if (!canvas.hasAttribute('data-ready')) canvas.dataset.ready = '';
        }
        id = requestAnimationFrame(render);
    }
    async function update() {
        if (!active()) {
            if (reduced || lost) release();
            else suspend();
            return;
        }
        if (!scene && !pending) {
            pending = true;
            try {
                const gl = canvas.getContext('webgl2', {
                    alpha: true,
                    antialias: true,
                    powerPreference: 'low-power',
                    failIfMajorPerformanceCaveat: true,
                });
                if (!gl || softwareOnly(gl)) {
                    unavailable = true;
                    return;
                }
                context = gl;
                const { createScene } = await import('./scene');
                if (!active()) return;
                scene = createScene(canvas, gl, night, low);
                resize();
            } catch {
                unavailable = true;
                release();
            } finally {
                pending = false;
            }
        }
        if (scene && !id) id = requestAnimationFrame(render);
    }
    const pointer = (e: PointerEvent) => {
        if (!active()) return;
        x = (e.clientX / innerWidth) * 2 - 1;
        y = (e.clientY / innerHeight) * 2 - 1;
    };
    const reset = () => {
        x = 0;
        y = 0;
    };
    const contextLost = (e: Event) => {
        e.preventDefault();
        lost = true;
        release();
    };
    const restored = () => {
        lost = false;
        void update();
    };
    const observer = new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        void update();
    });
    const size = new ResizeObserver(resize);
    size.observe(canvas);
    observer.observe(canvas);
    const life = new AbortController(),
        opts = { signal: life.signal, passive: true };
    // Apply preference changes and disposal together, outside the frame loop.
    function changeMotion(event: MediaQueryListEvent) {
        reduced = event.matches;
        void update();
    }
    motion.addEventListener('change', changeMotion);
    document.addEventListener('visibilitychange', update, opts);
    window.addEventListener('pointermove', pointer, opts);
    window.addEventListener('pointerdown', pointer, opts);
    window.addEventListener('pointercancel', reset, opts);
    window.addEventListener('blur', reset, opts);
    canvas.addEventListener('webglcontextlost', contextLost, {
        signal: life.signal,
    });
    canvas.addEventListener('webglcontextrestored', restored, opts);
    return () => {
        alive = false;
        motion.removeEventListener('change', changeMotion);
        life.abort();
        observer.disconnect();
        size.disconnect();
        release();
    };
}
