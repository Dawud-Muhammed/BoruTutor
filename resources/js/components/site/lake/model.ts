import {
    BoxGeometry,
    BufferGeometry,
    CatmullRomCurve3,
    Color,
    CylinderGeometry,
    DoubleSide,
    Float32BufferAttribute,
    Group,
    Matrix4,
    Mesh,
    MeshLambertMaterial,
    Quaternion,
    SphereGeometry,
    TubeGeometry,
    Vector3,
} from 'three';

export type Point = [number, number, number];
export type Frame = (seconds: number) => void;
export const v = (p: Point) => new Vector3(...p);
export function joint(parent: Group, x = 0, y = 0, z = 0) {
    const group = new Group();
    group.position.set(x, y, z);
    parent.add(group);
    return group;
}
export function random(seed: number) {
    return () => {
        seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0;
        return seed / 4294967296;
    };
}

// One indexed, vertex-coloured draw per rigid part, including small details
// like individual curls, windows and leaves. No external model downloads.
export class Part {
    private vertices: number[] = [];
    private normals: number[] = [];
    private indices: number[] = [];
    private colors: number[] = [];
    private geometry(
        g: BufferGeometry,
        color: number,
        at: Point,
        turn?: Quaternion,
    ) {
        const offset = this.vertices.length / 3,
            c = new Color(color);
        if (turn)
            g.applyMatrix4(new Matrix4().makeRotationFromQuaternion(turn));
        const p = g.getAttribute('position'),
            n = g.getAttribute('normal');
        for (let i = 0; i < p.count; i++) {
            this.vertices.push(
                at[0] + p.getX(i),
                at[1] + p.getY(i),
                at[2] + p.getZ(i),
            );
            this.normals.push(n.getX(i), n.getY(i), n.getZ(i));
            this.colors.push(c.r, c.g, c.b);
        }
        if (g.index)
            for (const j of g.index.array) this.indices.push(offset + j);
        else for (let j = 0; j < p.count; j++) this.indices.push(offset + j);
        g.dispose();
    }
    box(c: number, p: Point, s: Point, turn = 0) {
        this.geometry(new BoxGeometry(...s).rotateZ(turn), c, p);
    }
    oval(c: number, p: Point, s: Point, detail = 12, turn = 0) {
        this.geometry(
            new SphereGeometry(1, detail, Math.max(4, detail / 2))
                .scale(...s)
                .rotateZ(turn),
            c,
            p,
        );
    }
    rod(c: number, from: Point, to: Point, r: number, end = r, segments = 9) {
        const a = v(from),
            b = v(to),
            axis = b.clone().sub(a);
        this.geometry(
            new CylinderGeometry(end, r, axis.length(), segments),
            c,
            a.lerp(b, 0.5).toArray(),
            new Quaternion().setFromUnitVectors(
                new Vector3(0, 1, 0),
                axis.normalize(),
            ),
        );
    }
    line(c: number, points: Point[], radius: number, segments = 16) {
        this.geometry(
            new TubeGeometry(
                new CatmullRomCurve3(points.map(v)),
                segments,
                radius,
                6,
            ),
            c,
            [0, 0, 0],
        );
    }
    surface(
        c: number,
        u: number,
        w: number,
        at: (a: number, b: number) => Point,
    ) {
        const g = new BufferGeometry(),
            p: number[] = [],
            indices: number[] = [];
        for (let j = 0; j <= w; j++)
            for (let i = 0; i <= u; i++) {
                p.push(...at(i / u, j / w));
                if (i && j) {
                    const k = j * (u + 1) + i;
                    indices.push(k - u - 2, k - u - 1, k, k - u - 2, k, k - 1);
                }
            }
        g.setAttribute('position', new Float32BufferAttribute(p, 3));
        g.setIndex(indices);
        g.computeVertexNormals();
        this.geometry(g, c, [0, 0, 0]);
    }
    // y, half-width, depth, centre depth
    loft(c: number, rings: [number, number, number, number][], n = 24) {
        this.surface(c, n, rings.length - 1, (s, h) => {
            const [y, w, d, z] = rings[Math.round(h * (rings.length - 1))];
            return [
                w * Math.sin(s * 2 * Math.PI),
                y,
                z + d * Math.cos(s * 2 * Math.PI),
            ];
        });
    }
    attach(parent: Group) {
        const g = new BufferGeometry();
        g.setAttribute(
            'position',
            new Float32BufferAttribute(this.vertices, 3),
        );
        g.setAttribute('normal', new Float32BufferAttribute(this.normals, 3));
        g.setAttribute('color', new Float32BufferAttribute(this.colors, 3));
        g.setIndex(this.indices);
        const mesh = new Mesh(
            g,
            new MeshLambertMaterial({ vertexColors: true, side: DoubleSide }),
        );
        parent.add(mesh);
        return mesh;
    }
}
