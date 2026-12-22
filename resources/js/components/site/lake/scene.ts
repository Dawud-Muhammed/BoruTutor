import {
    DirectionalLight,
    Group,
    HemisphereLight,
    Mesh,
    OrthographicCamera,
    Scene,
    WebGLRenderer,
} from 'three';
import { book, shade } from './book';
import { landscape } from './landscape';
import { classroom } from './classroom';
import { science } from './science';
import { water } from './water';

export function createScene(
    canvas: HTMLCanvasElement,
    context: WebGL2RenderingContext,
    night: boolean,
    low: boolean,
) {
    const renderer = new WebGLRenderer({
        canvas,
        context,
        alpha: true,
        antialias: true,
    });
    const world = new Scene(),
        root = new Group();
    world.add(root);
    const camera = new OrthographicCamera(-8, 8, 3.32, -3.32, 0.1, 60);
    const height = 3.237;
    camera.position.set(0, height + 5.25, 23);
    camera.lookAt(0, height, 0);
    const fill = new HemisphereLight(
        night ? 0x92bcff : 0xfffaff,
        night ? 0xd9a8a9 : 0xffdcce,
        night ? 1.44 : 1.54,
    );
    const sunlight = new DirectionalLight(
        night ? 0xa9caff : 0xffedd8,
        night ? 1.57 : 2.12,
    );
    sunlight.position.set(-4, 8, 5);
    const rim = new DirectionalLight(
        night ? 0x478cff : 0xffdebd,
        night ? 2.96 : 1.28,
    );
    rim.position.set(2, 5, -6);
    world.add(fill, sunlight, rim);
    const shadow = shade(root, 0, 0.882, 0.36, 18.82, 6.46, 0.65);
    const pages = book(root, low),
        lake = water(root, night, low),
        hills = landscape(root, night, low);
    const student = classroom(root, false, low, night),
        tutor = classroom(root, true, low, night),
        instruments = science(root, night);
    let px = 0,
        py = 0;
    return {
        resize(w: number, h: number, ratio: number) {
            renderer.setSize(
                Math.round(w * ratio),
                Math.round(h * ratio),
                false,
            );
            camera.zoom = w < 600 ? 1.01 : 1;
            camera.updateProjectionMatrix();
        },
        draw(t: number, x: number, y: number) {
            px += (x - px) * 0.14;
            py += (y - py) * 0.14;
            root.rotation.y = px * 0.039;
            root.rotation.x = py * 0.015;
            root.position.y = 0.036 * Math.sin(t * 1.18);
            shadow.material.opacity = 0.61 - 0.052 * Math.sin(t * 1.18);
            shadow.position.y = 0.882 - root.position.y;
            pages(t);
            lake(t);
            hills(t, px);
            instruments(t, px);
            student(t);
            tutor(t);
            renderer.render(world, camera);
        },
        dispose() {
            world.traverse((object) => {
                if (object instanceof Mesh) {
                    object.geometry.dispose();
                    object.material.map?.dispose();
                    object.material.dispose();
                }
            });
            renderer.dispose();
        },
    };
}
