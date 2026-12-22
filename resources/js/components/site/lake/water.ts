import {
    Color,
    DoubleSide,
    Mesh,
    PlaneGeometry,
    ShaderMaterial,
    Vector2,
} from 'three';
import type { Group } from 'three';
import { joint, Part } from './model';

function boat(root: Group) {
    const hull = joint(root),
        p = new Part();
    for (let i = 0; i < 7; i++) {
        const d = 0.021 * i;
        p.line(
            i % 2 ? 0xb4732c : 0xe6a34c,
            [
                [-0.68 + d, 0.24 - d, 0],
                [-0.37, 0.105 - d, 0],
                [0.18, 0.09 - d, 0],
                [0.54, 0.16 - d, 0],
                [0.72, 0.33 - d, 0],
            ],
            0.034,
        );
    }
    p.rod(0x673515, [0, 0.07, 0], [0, 1.12, 0], 0.02, 0.012);
    p.surface(0xffdb91, 10, 8, (s, t) => [
        0.58 * s * (1 - t),
        0.2 + 0.82 * t + 0.088 * s,
        0.17 * Math.sin(s * Math.PI) * (1 - t),
    ]);
    p.surface(0xffecbc, 6, 8, (s, t) => [
        -0.39 * s * (1 - t) - 0.047,
        0.19 + 0.87 * t,
        0.13 * Math.sin(s * Math.PI) * (1 - t),
    ]);
    p.line(
        0xa7622b,
        [
            [-0.42, 0.19, 0],
            [-0.2, 0.51, 0],
            [-0.042, 1.11, 0],
            [0.61, 0.3, 0],
        ],
        0.01,
    );
    p.oval(0x273759, [-0.46, 0.21, 0], [0.079, 0.12, 0.065]);
    p.oval(0x7e451f, [-0.44, 0.36, 0], [0.054, 0.065, 0.06]);
    p.rod(0xe5a245, [-0.44, 0.404, 0], [-0.44, 0.465, 0], 0.115, 0.012);
    p.rod(0x8e5219, [-0.34, 0.3, 0.04], [-0.69, -0.02, 0.13], 0.013);
    p.attach(hull);
    return hull;
}

// Project the sail, hull, and island silhouettes into a rippled reflection.
// The wake origin and the hull share the same continuous path in lake space.
export function water(root: Group, night: boolean, low: boolean) {
    const hull = boat(root),
        boatPosition = new Vector2();
    const material = new ShaderMaterial({
        side: DoubleSide,
        uniforms: {
            time: { value: 0 },
            boat: { value: boatPosition },
            sky: { value: new Color(night ? 0x2146a2 : 0x78caff) },
            deep: { value: new Color(night ? 0x061641 : 0x145dc6) },
            sun: { value: new Color(night ? 0x83baff : 0xfffcec) },
        },
        vertexShader:
            'uniform float time; varying vec2 lake; void main(){vec3 p=position;lake=p.xy;p.z=0.018*sin(5.*p.x+6.*p.y+time*1.25)+0.009*cos(p.x*8.-time);gl_Position=projectionMatrix*modelViewMatrix*vec4(p,1.);}',
        fragmentShader: [
            'uniform float time; uniform vec2 boat; uniform vec3 sky,deep,sun; varying vec2 lake;',
            'void main(){ vec2 p=lake; float t=time; float k=sin(9.*p.x+3.*sin(8.*p.y+t)+t*.85);',
            'float r=sin(37.*p.y+sin(7.*p.x+t)+t*1.2)+.62*cos(56.*p.y+3.*k-t*.8)+.44*sin(117.*p.y+5.*p.x+t*2.);',
            'vec3 c=mix(deep,sky,clamp(.49+.073*p.y+.142*r,0.,1.));',
            'vec2 q=p-boat+vec2(r*.043,.035*k);float trail=length(vec2(q.x,q.y*.54));',
            'float arc=pow(.5+.5*sin(36.*trail-t*4.),6.)*max(0.,1.-trail*.9);',
            'float reflection=step(abs(q.x),.56)*(1.-smoothstep(-.32,0.,q.y))*smoothstep(-1.4,-.12,q.y);',
            'c=mix(c,deep,.69*reflection+.38*smoothstep(.6,1.,p.x)*smoothstep(-1.3,.6,p.y+.16*r));',
            'c+=sun*(.19*arc+.81*smoothstep(1.33,1.98,r)*(.35+.65*exp(-abs(p.x-.54))));',
            'gl_FragColor=vec4(c,1.);',
            '#include <tonemapping_fragment>',
            '#include <colorspace_fragment>',
            '}',
        ].join('\n'),
    });
    const lake = new Mesh(
        new PlaneGeometry(8, 5.33, low ? 24 : 64, low ? 12 : 32),
        material,
    );
    lake.rotation.x = -Math.PI / 2;
    lake.position.set(0, 2.116, -0.36);
    root.add(lake);
    return (t: number) => {
        const x = -0.54 + 1.01 * Math.sin(t * 0.16 - 0.32),
            z = 0.48 + 0.245 * Math.cos(t * 0.16 - 0.32);
        hull.position.set(
            x,
            2.116 + 0.018 * Math.sin(x * 5 - 6 * (z + 0.36) + t * 1.25),
            z,
        );
        hull.rotation.z = 0.037 * Math.sin(1.28 * t);
        hull.rotation.y = 0.18 * Math.sin(0.4 * t);
        material.uniforms.time.value = t;
        boatPosition.set(x, -z - 0.36);
    };
}
