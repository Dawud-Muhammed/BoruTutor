import type { Group } from 'three';
import { joint, Part, random } from './model';

const hair = 0x20131a;
export const skin = 0xa95834;

export function portrait(parent: Group, teacher: boolean, low: boolean) {
    const head = joint(parent, 0, 1.694, 0.06),
        face = new Part(),
        eyes = new Part();
    const eyeGroup = joint(head, 0, 0.017, 0),
        rand = random(teacher ? 9 : 53);
    face.loft(
        skin,
        [
            [-0.557, 0.069, 0.11, 0.206],
            [-0.51, 0.204, 0.259, 0.12],
            [-0.375, 0.332, 0.412, 0.031],
            [-0.191, 0.445, 0.47, 0],
            [-0.03, 0.465, 0.473, 0],
            [0.166, 0.479, 0.486, -0.016],
            [0.337, 0.445, 0.42, -0.02],
            [0.49, 0.316, 0.321, 0],
            [0.574, 0.08, 0.11, 0],
        ],
        32,
    );
    for (const side of [-1, 1]) {
        face.oval(
            skin,
            [side * 0.457, -0.058, -0.028],
            [0.112, 0.149, 0.075],
            16,
        );
        face.oval(
            0x74311d,
            [side * 0.492, -0.064, 0.024],
            [0.052, 0.084, 0.023],
        );
        if (teacher)
            face.oval(
                0xffd178,
                [side * 0.487, -0.191, 0.025],
                [0.038, 0.048, 0.04],
            );
        face.line(
            hair,
            [
                [side * 0.075, 0.116, 0.46],
                [side * 0.211, 0.168, 0.417],
                [side * 0.341, 0.122, 0.327],
            ],
            0.024,
            9,
        );
        // Lids follow the curve of each cheek. The gaze stays directed toward the work.
        const x = side * 0.192;
        const z = (dx: number) => 0.479 - dx * dx * 1.17;
        eyes.surface(0xfff9ed, 14, 4, (s, t) => {
            const dx = x + 0.225 * (s - 0.5);
            return [
                dx,
                (0.125 * t - 0.053) * Math.sin(Math.PI * s),
                z(dx) + 0.009,
            ];
        });
        const iris = x + (teacher ? -0.014 : 0.014);
        eyes.oval(
            0x321918,
            [iris, 0, z(iris) + 0.02],
            [0.057, 0.056, 0.023],
            14,
        );
        eyes.oval(0x110e14, [iris, 0, z(iris) + 0.034], [0.038, 0.043, 0.019]);
        eyes.oval(
            0xffffff,
            [iris + 0.015, 0.023, z(iris) + 0.054],
            [0.013, 0.014, 0.008],
            8,
        );
        eyes.line(
            hair,
            [
                [x - 0.118, 0.002, z(x - 0.118) + 0.009],
                [x, 0.069, z(x) + 0.011],
                [x + 0.113, 0.007, z(x + 0.113) + 0.009],
            ],
            0.013,
            10,
        );
        if (!teacher) {
            const frame = Array.from({ length: 21 }, (_, i) => {
                const angle = (i * Math.PI) / 10;
                const u = Math.sin(angle),
                    w = Math.cos(angle);
                const dx =
                    side *
                    (0.206 +
                        0.169 * Math.sign(u) * Math.pow(Math.abs(u), 0.61));
                return [
                    dx,
                    0.017 + 0.133 * Math.sign(w) * Math.pow(Math.abs(w), 0.65),
                    0.577 - dx * dx * 0.67,
                ] as [number, number, number];
            });
            face.line(0x14233e, frame, 0.019, 28);
            face.line(
                0x13223e,
                [
                    [side * 0.377, 0.066, 0.48],
                    [side * 0.46, 0.071, 0.294],
                    [side * 0.493, 0.053, -0.07],
                ],
                0.021,
            );
        }
    }
    if (!teacher)
        face.rod(
            0x162039,
            [-0.048, 0.055, 0.569],
            [0.048, 0.055, 0.569],
            0.019,
        );
    face.oval(skin, [0, -0.043, 0.454], [0.069, 0.162, 0.081]);
    face.oval(0xb76135, [0, -0.137, 0.506], [0.091, 0.068, 0.074]);
    for (const s of [-1, 1]) {
        face.oval(skin, [s * 0.07, -0.148, 0.488], [0.05, 0.045, 0.052]);
        face.oval(0x62251d, [s * 0.061, -0.174, 0.536], [0.023, 0.013, 0.009]);
    }
    const smile = teacher ? 0.062 : 0.029;
    face.line(
        0x77242a,
        [
            [-0.158, -0.308 + smile, 0.424],
            [0, -0.297, 0.49],
            [0.158, -0.308 + smile, 0.424],
        ],
        teacher ? 0.034 : 0.023,
    );
    face.line(
        teacher ? 0xb6443a : 0x9d3c31,
        [
            [-0.12, -0.302, 0.447],
            [0, -0.336, 0.48],
            [0.12, -0.302, 0.447],
        ],
        0.026,
    );
    if (teacher)
        face.line(
            0xffeadd,
            [
                [-0.136, -0.25, 0.459],
                [0, -0.294, 0.509],
                [0.136, -0.25, 0.459],
            ],
            0.019,
        );
    face.oval(hair, [0, 0.311, -0.092], [0.557, 0.424, 0.557], 24);
    face.oval(hair, [0, 0.097, -0.262], [0.52, 0.484, 0.369], 24);
    if (teacher) face.oval(hair, [0, 0.535, -0.591], [0.412, 0.417, 0.386], 18);
    for (let i = 0; i < (low ? 74 : 188); i++) {
        const a = i * 2.4,
            b = rand() * 1.77;
        const r = (teacher ? 0.077 : 0.09) + rand() * 0.064;
        const c = [0x36222a, 0x291d20, 0x160e15, 0x2c1a16][i % 4];
        if (teacher && i % 2) {
            face.oval(
                c,
                [
                    0.387 * Math.sin(a) * Math.cos(i),
                    0.543 + 0.379 * Math.sin(i),
                    -0.595 + 0.38 * Math.cos(a) * Math.cos(i),
                ],
                [r, r, r],
                7,
            );
        } else {
            face.oval(
                c,
                [
                    0.48 * Math.sin(a) * Math.sin(b),
                    0.366 + 0.315 * Math.cos(b) - 0.083 * (1 - Math.cos(a)),
                    -0.089 + 0.5 * Math.cos(a) * Math.sin(b),
                ],
                [r, r * 1.1, r],
                7,
            );
        }
    }
    if (teacher)
        for (const sign of [-1, 1]) {
            face.line(
                hair,
                [
                    [sign * 0.347, 0.38, 0.2],
                    [sign * 0.459, 0.23, 0.25],
                    [sign * 0.403, 0.106, 0.312],
                    [sign * 0.452, -0.025, 0.25],
                    [sign * 0.421, -0.14, 0.26],
                ],
                0.022,
            );
        }
    face.attach(head);
    eyes.attach(eyeGroup);
    return (t: number) => {
        const phase = (t + (teacher ? 2.55 : 0.3)) % (teacher ? 5.8 : 4.7);
        eyeGroup.scale.y =
            0.065 + 0.935 * Math.min(1, Math.abs(phase - 0.2) * 11);
        head.rotation.y =
            (teacher ? -0.383 : 0.379) + 0.062 * Math.sin(t * 0.82);
        head.rotation.x =
            (teacher ? -0.058 : 0.351) + 0.037 * Math.sin(t * 1.35);
        head.rotation.z = teacher ? -0.038 + 0.032 * Math.sin(t) : -0.094;
    };
}
