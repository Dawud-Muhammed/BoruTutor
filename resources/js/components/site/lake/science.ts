import type { Group } from 'three';
import { joint, Part } from './model';
import type { Point } from './model';

export function science(root: Group, night: boolean) {
    const paths = new Part(),
        blue = night ? 0x7bb9ff : 0x1455ff,
        orange = 0xe15a22;
    const atom = joint(root, -5.91, 5.76, -0.06),
        rings = new Part();
    for (const a of [0, Math.PI / 3, (2 * Math.PI) / 3]) {
        const samples = Array.from({ length: 33 }, (_, i) => {
            const u = Math.cos((i * Math.PI) / 16) * 0.206,
                w = Math.sin((i * Math.PI) / 16) * 0.516;
            return [
                Math.cos(a) * u - Math.sin(a) * w,
                Math.sin(a) * u + Math.cos(a) * w,
                0.117 * Math.sin((i * Math.PI) / 16 + a),
            ] as Point;
        });
        rings.line(blue, samples, 0.011, 46);
    }
    rings.oval(orange, [0, 0, 0], [0.097, 0.097, 0.097]);
    rings.attach(atom);
    const plane = joint(root, 5.92, 5.87, 0),
        paper = new Part();
    const a: Point = [-0.43, 0.029, 0.08],
        b: Point = [0.38, 0.34, 0.146],
        c: Point = [-0.25, -0.315, 0.12],
        d: Point = [0.072, -0.277, 0.12];
    for (const [u, w] of [
        [a, b],
        [a, [-0.264, -0.086, 0]],
        [[-0.264, -0.086, 0], b],
        [[-0.264, -0.086, 0], c],
        [c, [-0.16, -0.14, 0]],
        [[-0.16, -0.14, 0], b],
        [[-0.16, -0.14, 0], d],
        [d, b],
    ] as [Point, Point][])
        paper.rod(blue, u, w, 0.011);
    paper.attach(plane);
    for (const sign of [-1, 1]) {
        paths.line(
            blue,
            [
                [sign * 3.34, 3.985, -0.17],
                [sign * 4.16, 4.348, -0.17],
                [sign * 4.98, 5.321, -0.17],
                [sign * 5.405, 5.544, -0.17],
            ],
            0.0078,
            34,
        );
    }
    paths.oval(orange, [5.134, 5.44, -0.158], [0.099, 0.099, 0.099]);
    paths.attach(root);
    const maths = joint(root, -4.242, 4.69, -0.17),
        pi = new Part();
    for (const x of [-0.057, 0.057])
        pi.rod(blue, [x, 0.065, 0], [x - 0.016, -0.073, 0], 0.012);
    pi.rod(blue, [-0.106, 0.068, 0], [0.104, 0.068, 0], 0.014);
    pi.attach(maths);
    return (t: number, x: number) => {
        atom.rotation.z = t * 0.153;
        atom.rotation.y = 0.36 * Math.sin(t * 0.67) + x * 0.16;
        atom.position.y = 5.76 + 0.039 * Math.cos(t * 1.12);
        plane.position.x = 5.92 + 0.165 * Math.sin(0.77 * t);
        plane.position.y =
            5.87 + 0.094 * Math.sin(t * 0.77) + 0.04 * Math.cos(1.54 * t);
        plane.rotation.z = 0.085 * Math.cos(t * 0.77) - 0.06 * x;
        maths.position.y = 4.72 + 0.051 * Math.sin(t * 1.5);
        maths.rotation.z = 0.093 * Math.cos(0.76 * t);
    };
}
