import type { Group } from 'three';
import { joint, Part, random } from './model';
import { shade } from './book';

function acacia(
    root: Group,
    x: number,
    y: number,
    z: number,
    scale: number,
    low: boolean,
) {
    const tree = joint(root, x, y, z);
    tree.scale.setScalar(scale);
    const wood = new Part(),
        leaves = new Part(),
        rand = random(x > 0 ? 53 : 25);
    const crown = joint(tree, 0, 1.65, 0);
    wood.line(
        0x734026,
        [
            [0, 0, 0],
            [0.11, 0.73, 0],
            [0, 1.41, 0],
            [-0.12, 1.77, 0],
        ],
        0.087,
    );
    for (let i = 0; i < 11; i++) {
        const a = i * 2.4,
            r = Math.sqrt(i / 10),
            dx = Math.cos(a) * r * 1.08,
            dz = Math.sin(a) * r * 0.84;
        const h = 2.12 - 0.31 * r * r + rand() * 0.14;
        wood.rod(
            0x74442c,
            [0.07, 1.15 + rand() * 0.27, 0],
            [dx * 0.68, h - 0.31, dz * 0.75],
            0.052,
            0.032,
        );
        wood.rod(
            0x835332,
            [dx * 0.68, h - 0.31, dz * 0.75],
            [dx, h, dz],
            0.038,
            0.02,
        );
        leaves.oval(0x4a5a1b, [dx, h - 1.7, dz], [0.41, 0.11, 0.39], 8);
        for (let j = 0; j < (low ? 4 : 11); j++) {
            const u = rand() - 0.5,
                b = rand() - 0.5;
            leaves.oval(
                [0x819b27, 0xa8ac32, 0x6d9326, 0x578127][j % 4],
                [dx + u * 0.65, h - 1.6 + rand() * 0.08, dz + b * 0.61],
                [0.175 + rand() * 0.11, 0.098, 0.19],
                6,
            );
        }
    }
    wood.attach(tree);
    leaves.attach(crown);
    return (t: number) => {
        tree.rotation.z = Math.sin(t * 0.64 + x) * 0.013;
        crown.rotation.y = Math.sin(t * 1.14 - x) * 0.042;
    };
}

function hills(part: Part, night: boolean) {
    const rand = random(289);
    const layers = night
        ? [0x42518a, 0x354988, 0x283673, 0x202959]
        : [0xa4d5fa, 0x6eb2f8, 0x397edb, 0x1b52b4];
    layers.forEach((c, k) => {
        const peak = (s: number) => {
            const x = (s - 0.5) * 15.2;
            return (
                2.71 -
                0.13 * k +
                Math.pow(Math.abs(x / 7.7), 2) * 1.24 +
                0.115 * Math.sin(3 * x + k) +
                0.09 * Math.cos(5 * x - 2 * k) +
                0.25 * Math.sin(1.8 * x + k) * Math.abs(x / 7.7)
            );
        };
        const samples = Array.from(
            { length: 81 },
            (_, i) => peak(i / 80) + 0.06 * rand(),
        );
        part.surface(c, 80, 5, (s, t) => [
            (s - 0.5) * (15.04 - 0.97 * t),
            1.54 + (samples[Math.round(s * 80)] - 1.54) * t,
            -3.62 + 0.22 * k + 0.16 * Math.sin(s * 39 + t * 7 + k),
        ]);
    });
    for (const side of [-1, 1]) {
        for (let k = 0; k < 3; k++) {
            part.surface([0x1455ee, 0xe4b078, 0xfce1b3][k], 40, 3, (s, t) => [
                side * (4.9 + 2.47 * s - 0.34 * t * t),
                1.65 +
                    t *
                        (1.13 -
                            0.16 * k +
                            Math.sin(s * 3.08) * 1.32 +
                            0.079 * Math.sin(16 * s + k)),
                -2.4 + k * 0.29 + 0.27 * Math.sin(s * 16) * t,
            ]);
        }
    }
}

function island(land: Part, lit: Part, night: boolean) {
    const rand = random(10);
    for (const [x, y, z, r] of [
        [1.69, 2.13, -0.74, 1.2],
        [1.1, 2.24, -2.69, 2.26],
    ]) {
        land.oval(0x8c733d, [x, y - 0.12, z], [r, 0.26, 0.6], 20);
        for (let i = 0; i < 36; i++) {
            const a = i * 2.41,
                size = 0.1 + rand() * 0.18;
            land.oval(
                [0x356441, 0x76962e, 0x4c832d, 0x96a737][i % 4],
                [
                    x + Math.cos(a) * r * 0.87,
                    y + rand() * 0.16,
                    z + 0.37 * Math.sin(a),
                ],
                [size, size * 0.88, size],
                7,
            );
        }
    }
    const window = night ? 0xffb959 : 0x5f4a34;
    for (let i = 0; i < 13; i++) {
        const x = -0.43 + i * 0.263,
            h = 0.32 + rand() * 0.31,
            z = -2.8 + 0.16 * rand();
        land.box(
            i % 3 ? 0xd7af77 : 0xf5cd98,
            [x, 2.4 + h / 2, z],
            [0.28, h, 0.36],
        );
        land.box(0xbb7548, [x, 2.4 + h, z], [0.3, 0.035, 0.39]);
        for (let j = 0; j < 3; j++)
            lit.box(
                window,
                [x - 0.08 + j * 0.08, 2.29 + h, z + 0.185],
                [0.036, 0.073, 0.016],
            );
        if (i % 4 === 0) {
            land.rod(
                0xefcd99,
                [x, 2.54, z + 0.08],
                [x, 2.6 + h, z + 0.08],
                0.126,
            );
            land.rod(
                0x864e31,
                [x, 2.6 + h, z + 0.08],
                [x, 2.7 + h, z + 0.08],
                0.154,
                0.014,
            );
        }
    }
    land.rod(0xd29252, [0.94, 2.6, -2.4], [0.94, 3.32, -2.4], 0.047, 0.03);
    land.line(
        0x975e2d,
        [
            [0.94, 3.22, -2.4],
            [0.94, 3.34, -2.4],
            [0.94, 3.43, -2.4],
        ],
        0.016,
        3,
    );
    land.rod(
        0xffdda9,
        [1.8, 2.16, -0.68],
        [1.8, 2.69, -0.68],
        0.284,
        0.267,
        12,
    );
    land.rod(
        0x9d4a22,
        [1.8, 2.69, -0.68],
        [1.8, 2.96, -0.68],
        0.398,
        0.021,
        12,
    );
    land.rod(0xeeb152, [1.8, 2.91, -0.68], [1.8, 3.09, -0.68], 0.015);
    for (let i = -1; i <= 1; i++)
        lit.box(
            window,
            [1.8 + i * 0.129, 2.53, -0.412 - Math.abs(i) * 0.036],
            [0.068, 0.171, 0.015],
        );
}

// Separate near and distant anchors preserve the horizon during parallax.
export function landscape(root: Group, night: boolean, low: boolean) {
    const far = joint(root),
        land = new Part(),
        lights = new Part(),
        ridges = new Part();
    hills(ridges, night);
    ridges.attach(far);
    island(land, lights, night);
    land.attach(root);
    const windows = lights.attach(root);
    if (night) windows.material.emissive.setHex(0xff8e28);
    const trees = [
        acacia(root, -6.5, 2.13, -1.52, 1, low),
        acacia(root, 6.49, 2.23, -1.5, 1.02, low),
        acacia(root, -2.39, 2.09, 0.14, 0.46, low),
        acacia(root, -6.83, 2.16, -0.63, 0.54, low),
    ];
    const shore = new Part();
    for (const s of [-1, 1]) {
        shore.oval(0xf3c58b, [s * 4.95, 2.035, -0.23], [2.43, 0.31, 2.15], 26);
        shade(root, s * 5.02, 2.33, 0.22, 5.3, 3.35, 0.54);
    }
    shore.oval(0x73903e, [-2.39, 2.126, 0.12], [0.53, 0.107, 0.55]);
    shore.attach(root);
    const birds = joint(far, 0, 3.04, -2.92),
        wings = new Part();
    for (const [x, y, k] of [
        [-0.8, 0.06, 0.083],
        [-0.52, 0.18, 0.067],
        [-1.11, 0.11, 0.052],
    ]) {
        wings.line(
            0x415b8e,
            [
                [x - k, y, 0],
                [x - k * 0.48, y + 0.019, 0],
                [x, y - 0.03, 0],
                [x + k * 0.48, y + 0.018, 0],
                [x + k, y, 0],
            ],
            0.01,
            8,
        );
    }
    wings.attach(birds);
    return (t: number, x: number) => {
        for (const tree of trees) tree(t);
        far.position.x = -x * 0.091;
        birds.position.x = 0.41 * Math.sin(0.22 * t);
        birds.position.y = 3.03 + 0.033 * Math.sin(t * 1.7);
    };
}
