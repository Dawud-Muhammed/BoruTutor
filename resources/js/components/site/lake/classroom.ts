import {
    CanvasTexture,
    Mesh,
    MeshBasicMaterial,
    PlaneGeometry,
    SRGBColorSpace,
} from 'three';
import type { Group } from 'three';
import { Part, joint } from './model';
import { portrait, skin } from './portrait';
import { shade } from './book';

const blue = 0x0a3bb1,
    linen = 0xfff9ee,
    clay = 0xb83e1b;
function board(parent: Group, night: boolean) {
    const root = joint(parent, -1.58, 0.952, 0.55);
    root.rotation.y = 0.124;
    root.rotation.z = 0.028;
    const panel = new Part();
    panel.box(0x6b5847, [0, 0, 0], [1.91, 1.87, 0.104]);
    panel.box(0xfffbf6, [0, 0, 0.047], [1.86, 1.812, 0.037]);
    panel.box(0x6b5847, [0, -0.96, 0], [0.097, 0.35, 0.09]);
    panel.box(0x69574a, [0, -1.09, 0], [0.83, 0.077, 0.32]);
    panel.attach(root);
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 384;
    const c = canvas.getContext('2d')!;
    c.fillStyle = '#fffefa';
    c.fillRect(0, 0, 384, 384);
    c.lineWidth = 5;
    c.fillStyle = c.strokeStyle = '#1241bb';
    c.beginPath();
    c.moveTo(92, 60);
    c.lineTo(92, 231);
    c.lineTo(293, 231);
    c.closePath();
    c.moveTo(92, 207);
    c.lineTo(116, 207);
    c.lineTo(116, 231);
    c.stroke();
    c.font = 'italic 49px serif';
    c.fillText('a', 178, 274);
    c.fillText('b', 47, 173);
    c.fillText('c', 214, 129);
    c.fillText('c² = a² + b²', 72, 343);
    const map = new CanvasTexture(canvas);
    map.colorSpace = SRGBColorSpace;
    const label = new Mesh(
        new PlaneGeometry(1.81, 1.77),
        new MeshBasicMaterial({ map, color: night ? 0x9cb5eb : 0xffffff }),
    );
    label.position.z = 0.069;
    root.add(label);
}

function furniture(parent: Group, teacher: boolean, night: boolean) {
    const p = new Part(),
        side = teacher ? -1 : 1;
    p.box(0xac5727, [side * 0.316, -0.127, 0.467], [4.082, 0.178, 1.57]);
    p.box(0xe4a867, [side * 0.316, -0.033, 0.467], [4.114, 0.084, 1.581]);
    p.box(0x764639, [-side * 0.971, 0.119, -0.696], [0.445, 1.477, 0.29]);
    for (const i of [-1, 1])
        p.box(0x8d4829, [i * 1.13, -0.35, 0.61], [0.167, 0.52, 0.245]);
    shade(parent, 0, 0.019, 0.703, 3.95, 1.05, 0.52);
    if (teacher) {
        board(parent, night);
        for (let j = 0; j < 3; j++) {
            const c = [clay, 0x234cb1, 0x9c4e1b][j];
            const x = 1.15 - j * 0.033,
                y = 0.09 + j * 0.16;
            p.box(c, [x, y, 0.75], [1.04, 0.151, 0.624]);
            p.box(0xffe6b8, [x + 0.022, y, 1.023], [0.997, 0.097, 0.115]);
        }
    } else {
        p.box(0xfefbff, [0.14, 0.059, 0.989], [1.61, 0.073, 0.58]);
        for (let j = 0; j < 6; j++)
            p.box(
                0x8fa5cf,
                [0.13, 0.099, 0.81 + 0.079 * j],
                [1.46, 0.002, 0.009],
            );
        p.box(0x928a85, [1.43, 0.082, 0.38], [1.415, 0.079, 0.763]);
        const display = joint(parent, 1.43, 0.072, 0.754),
            screen = new Part();
        screen.box(0x433839, [0, 0.475, 0], [1.451, 0.95, 0.063]);
        screen.box(0x94959d, [0, 0.48, 0.028], [1.432, 0.923, 0.042]);
        screen.oval(0xcfced2, [0, 0.517, 0.062], [0.084, 0.084, 0.008]);
        screen.attach(display);
        display.rotation.x = 0.357;
        display.rotation.y = -0.346;
    }
    p.attach(parent);
}
function body(root: Group, teacher: boolean) {
    const p = new Part(),
        cloth = teacher ? clay : blue;
    p.loft(cloth, [
        [-0.29, 0.75, 0.436, 0],
        [0.39, 0.737, 0.48, 0],
        [0.8, 0.826, 0.454, 0.027],
        [0.972, 0.662, 0.416, 0],
        [1.1, 0.291, 0.255, 0],
        [1.103, 0, 0, 0],
    ]);
    p.rod(skin, [0, 0.827, 0.09], [0, 1.447, 0.057], 0.191, 0.212);
    p.surface(linen, 2, 8, (s, t) => [
        (s - 0.5) * (0.63 * t + 0.027),
        0.426 + 0.657 * t,
        0.506 - 0.078 * t * t,
    ]);
    for (const side of [-1, 1]) {
        const x = side * 0.344;
        p.line(
            teacher ? 0x8e2f17 : 0xf7f5e3,
            [
                [0, 0.393, 0.52],
                [x * 0.69, 0.765, 0.504],
                [x, 1.082, 0.431],
            ],
            0.041,
        );
        if (!teacher) {
            p.line(
                0xeab044,
                [
                    [0, 0.304, 0.502],
                    [x * 0.773, 0.71, 0.482],
                    [x + 0.076 * side, 1.035, 0.342],
                ],
                0.014,
            );
            p.oval(
                linen,
                [side * 0.202, 1.016, 0.327],
                [0.136, 0.218, 0.065],
                10,
                side * 0.49,
            );
        } else {
            p.line(
                0xda6734,
                [
                    [side * 0.239, 0.306, 0.482],
                    [side * 0.478, 0.711, 0.397],
                    [side * 0.376, 1.044, 0.278],
                ],
                0.095,
            );
        }
    }
    p.attach(root);
}

function hand(parent: Group, teacher: boolean) {
    const p = new Part(),
        sign = teacher ? -1 : 1;
    p.oval(skin, [0, 0, 0], [0.186, 0.104, 0.136]);
    for (let j = 0; j < 4; j++) {
        const z = 0.089 - j * 0.052;
        p.rod(
            skin,
            [sign * 0.078, 0.018, z],
            [sign * (0.266 - 0.016 * j), -0.042, z],
            0.039,
            0.03,
        );
        p.oval(
            skin,
            [sign * (0.26 - 0.016 * j), -0.043, z],
            [0.038, 0.031, 0.038],
            8,
        );
    }
    p.rod(
        skin,
        [-0.032, 0.033, 0.092],
        [sign * 0.109, -0.022, 0.17],
        0.061,
        0.036,
    );
    if (teacher) {
        p.rod(0x121831, [0.185, -0.136, 0.145], [-0.378, 0.18, 0.146], 0.027);
        p.rod(
            0xfbf3cf,
            [-0.378, 0.18, 0.146],
            [-0.457, 0.225, 0.149],
            0.025,
            0.006,
        );
    } else {
        p.rod(0xe49218, [-0.235, 0.448, 0.092], [0.116, -0.099, 0.139], 0.027);
        p.rod(
            0x71492c,
            [0.116, -0.099, 0.139],
            [0.151, -0.153, 0.14],
            0.031,
            0.004,
        );
    }
    p.attach(parent);
}

export function classroom(
    root: Group,
    teacher: boolean,
    low: boolean,
    night: boolean,
) {
    const side = teacher ? -1 : 1,
        shirt = teacher ? clay : 0xe1e9ff;
    const desk = joint(root, -side * 5.19, 2.642, 0.446);
    desk.rotation.y = 0.077 * side;
    furniture(desk, teacher, night);
    const upper = joint(desk, 0, 0, -0.143);
    upper.rotation.y = 0.273 * side;
    body(upper, teacher);
    const head = portrait(upper, teacher, low);
    const arms = new Part();
    // The near arm rests on the table. Rotate the forearm at its elbow.
    const arm = joint(desk, -side * 0.953, 0.181, 0.67),
        forearm = new Part();
    arms.rod(
        shirt,
        [-side * 0.622, 0.85, 0.082],
        [-side * 0.953, 0.193, 0.648],
        0.239,
        0.195,
    );
    arms.oval(shirt, [-side * 0.63, 0.848, 0.08], [0.249, 0.236, 0.256]);
    arms.oval(shirt, [-side * 0.947, 0.203, 0.654], [0.211, 0.179, 0.207]);
    forearm.rod(shirt, [0, 0, 0], [0.683 * side, 0.046, 0.217], 0.193, 0.135);
    forearm.rod(
        linen,
        [0.625 * side, 0.042, 0.193],
        [0.756 * side, 0.047, 0.224],
        0.151,
        0.148,
    );
    forearm.attach(arm);
    const wrist = joint(arm, side * 0.876, 0.067, 0.25);
    if (!teacher) hand(wrist, false);

    if (teacher) {
        arms.oval(
            skin,
            [-0.023, 0.28, 0.934],
            [0.231, 0.095, 0.138],
            12,
            0.133,
        );
        arms.rod(
            skin,
            [-0.057, 0.268, 0.984],
            [-0.369, 0.39, 0.962],
            0.079,
            0.041,
        );
        arms.rod(
            clay,
            [-0.571, 0.886, 0.057],
            [-0.632, 0.448, 0.832],
            0.207,
            0.158,
        );
        arms.oval(clay, [-0.632, 0.448, 0.832], [0.162, 0.171, 0.162]);
    } else {
        arms.rod(
            shirt,
            [0.511, 0.825, -0.138],
            [0.844, 0.17, 0.259],
            0.18,
            0.139,
        );
        arms.oval(skin, [0.952, 0.173, 0.375], [0.217, 0.097, 0.122]);
    }
    arms.attach(desk);
    const gesture = joint(desk, -0.632, 0.448, 0.832);
    if (teacher) {
        const sleeve = new Part();
        sleeve.rod(clay, [0, 0, 0], [-0.325, 0.589, 0.076], 0.166, 0.121);
        sleeve.rod(
            linen,
            [-0.298, 0.534, 0.066],
            [-0.35, 0.64, 0.082],
            0.133,
            0.127,
        );
        sleeve.attach(gesture);
        hand(joint(gesture, -0.419, 0.711, 0.097), true);
    }
    return (t: number) => {
        const breath = 0.011 * Math.sin(t * 1.85 + side);
        upper.scale.y = 1 + breath;
        head(t);
        if (teacher)
            gesture.rotation.z =
                0.19 * Math.sin(t * 1.16) + 0.083 * Math.cos(t * 2.08);
        else {
            arm.rotation.y =
                0.055 * Math.sin(t * 3.36) + 0.029 * Math.cos(t * 6.28);
            wrist.rotation.z = 0.083 * Math.sin(5.66 * t);
        }
    };
}
