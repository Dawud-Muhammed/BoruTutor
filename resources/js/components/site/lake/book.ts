import {
    CanvasTexture,
    DoubleSide,
    Mesh,
    MeshBasicMaterial,
    PlaneGeometry,
} from 'three';
import type { Group } from 'three';
import { joint, Part } from './model';

// A tight spine, a raised shoulder and a gently falling fore-edge.
const fold = (s: number) =>
    0.58 * (1 - Math.exp(-13 * s)) -
    0.37 * s -
    0.155 * s * s +
    0.042 * Math.sin(5.8 * s);
export function shade(
    root: Group,
    x: number,
    y: number,
    z: number,
    w: number,
    d: number,
    opacity: number,
) {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 64;
    const ctx = canvas.getContext('2d')!;
    const fade = ctx.createRadialGradient(32, 32, 1, 32, 32, 32);
    fade.addColorStop(0, '#140d19');
    fade.addColorStop(0.54, '#160d1eac');
    fade.addColorStop(1, '#160d1e00');
    ctx.fillStyle = fade;
    ctx.fillRect(0, 0, 64, 64);
    const texture = new CanvasTexture(canvas);
    const mesh = new Mesh(
        new PlaneGeometry(w, d),
        new MeshBasicMaterial({
            map: texture,
            transparent: true,
            opacity,
            depthWrite: false,
            side: DoubleSide,
        }),
    );
    mesh.rotation.x = -Math.PI / 2;
    mesh.position.set(x, y, z);
    root.add(mesh);
    return mesh;
}
export function book(root: Group, low: boolean) {
    const sheets = new Part(),
        loose = joint(root),
        top = new Part(),
        ribbon = joint(root, 0, 1.34, 2.93);
    for (const sign of [-1, 1]) {
        const leaf = (
            part: Part,
            color: number,
            level: number,
            depth: number,
            width: number,
            thickness: number,
            flare: number,
        ) => {
            const y = (s: number) => level + fold(s) + flare * s * s;
            const x = (s: number, t: number) => sign * s * (width - 0.98 * t);
            part.surface(color, 66, 9, (s, t) => {
                const dip = Math.min(
                    1,
                    Math.max(0.42 * Math.min(1, (1 - s) * 9), (0.61 - s) * 9),
                    t * 8,
                );
                return [
                    x(s, t),
                    y(s) - Math.max(0, level - 1.36) * dip,
                    depth * (1 - 2 * t),
                ];
            });
            part.surface(color, 66, 1, (s, t) => [
                x(s, 0),
                y(s) - thickness * (1 - t),
                depth,
            ]);
            part.surface(color, 1, 1, (s, t) => [
                x(1, s),
                y(1) - thickness * t,
                depth * (1 - 2 * s),
            ]);
        };
        leaf(sheets, 0x061857, 1.32, 3.09, 7.81, 0.13, 0);
        leaf(sheets, 0x1455ff, 1.385, 3.12, 7.84, 0.076, 0);
        const count = low ? 9 : 17;
        for (let i = 0; i < count; i++) {
            const a = i / count;
            leaf(
                sheets,
                [0xf9e2bf, 0xe5be8d, 0xffecc7, 0xf2cda1][i % 4],
                1.41 + a * 0.57,
                2.98 - 0.11 * a + 0.022 * Math.sin(i * 2),
                7.67 - 0.12 * a,
                0.64 / count,
                a * a * 0.12,
            );
        }
        for (let i = 0; i < 4; i++) {
            leaf(
                i === 3 ? top : sheets,
                0xf2d6a6 + i * 0x20205,
                1.992 + 0.032 * i,
                2.89 - i * 0.052,
                7.68 - i * 0.104,
                0.024,
                0.17 + i * 0.144,
            );
        }
        sheets.line(
            0x0b39b6,
            [
                [0, 1.25, 3.1],
                [0.36 * sign, 1.3, 3.1],
                [0.73 * sign, 1.63, 3.09],
                [1.4 * sign, 1.74, 3.08],
            ],
            0.092,
        );
    }
    sheets.attach(root);
    top.attach(loose);
    const tail = new Part();
    tail.surface(0xc94218, 16, 12, (s, t) => [
        (s - 0.5) * (0.65 + t * 0.31),
        0.13 - t * (0.693 - 0.201 * (1 - Math.abs(s * 2 - 1))),
        0.25 + t * 0.95 - 0.32 * t * t + 0.033 * Math.sin(s * 7),
    ]);
    tail.attach(ribbon);
    return (t: number) => {
        loose.rotation.x = 0.006 * Math.sin(t * 1.53);
        ribbon.rotation.y = 0.04 * Math.sin(t * 1.1);
        ribbon.rotation.x = 0.024 * Math.cos(t * 0.94);
    };
}
