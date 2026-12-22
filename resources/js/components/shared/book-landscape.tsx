export default function BookLandscape({ className }: { className?: string }) {
    return (
        <svg
            className={className}
            data-landscape=""
            aria-hidden="true"
            viewBox="0 0 540 440"
            fill="none"
        >
            <defs>
                <linearGradient id="sky" x2="0" y2="1">
                    <stop stopColor="var(--blue)" stopOpacity=".14" />
                    <stop
                        offset="1"
                        stopColor="var(--blue)"
                        stopOpacity=".02"
                    />
                </linearGradient>
                <linearGradient id="paper">
                    <stop stopColor="var(--paper)" />
                    <stop offset=".7" stopColor="var(--paper)" />
                    <stop offset="1" stopColor="#cdd8f2" />
                </linearGradient>
                <linearGradient id="sun" x2="0" y2="1">
                    <stop stopColor="var(--clay)" />
                    <stop offset="1" stopColor="#ffad93" />
                </linearGradient>
                <g id="page">
                    <path
                        fill="var(--blue)"
                        stroke="var(--blue)"
                        strokeWidth="12"
                        strokeLinejoin="round"
                        d="m270 308-135-85-104 85 210 60q14 13 29 13"
                    />
                    <path
                        fill="#afc4f3"
                        d="m270 325-136-80-92 52 3 10 193 56q14 3 32 14"
                    />
                    <path
                        fill="url(#paper)"
                        d="M270 322q-11-48-141-102l-88 78q74 12 176 48 36 6 53 30Z"
                    />
                    <path
                        stroke="#bdccef"
                        d="M270 370C234 332 89 312 48 293m222 71C234 322 84 306 59 283m211 72C232 312 97 298 61 276"
                    />
                    <path
                        fill="url(#paper)"
                        d="M270 338C249 276 151 258 105 203L45 278C131 312 246 302 270 361Z"
                    />
                    <path
                        fill="#bbcafa"
                        d="M270 333C249 270 143 244 110 201L59 262C101 298 227 289 270 353Z"
                    />
                    <path
                        fill="url(#paper)"
                        d="M270 323C249 260 164 227 125 189L70 249C136 291 239 286 270 347Z"
                    />
                </g>
                <g id="tree">
                    <path
                        stroke="var(--ink)"
                        strokeLinecap="round"
                        strokeWidth="4"
                        d="m0 0-1-35 13-12M0-23l-18-17M-8-31l-2-13M-1-14l17-16"
                    />
                    <path
                        fill="var(--ink)"
                        d="M-33-37c-3-7 4-12 13-14 0-7 18-10 20-9 6-8 23 0 24 3 19 3 19 13 11 13l-21 1-7 6zm44 9c2-10 30-10 28-3-1 5-31 5-28 3"
                    />
                </g>
                <path id="spark" d="m0-12 3 9 9 3-9 3-3 9-3-9-9-3 9-3Z" />
            </defs>
            <ellipse
                cx="270"
                cy="392"
                rx="215"
                ry="11"
                fill="var(--ink)"
                opacity=".08"
            />
            <path
                className="book-orbit"
                d="M92 242C-52 259 99 133 265 75S575 39 470 139"
                strokeWidth="1.7"
                pathLength="1"
                opacity=".65"
            />
            <circle cx="470" cy="139" r="5" fill="var(--clay)" />
            <circle cx="269" cy="211" r="188" fill="url(#sky)" />
            <circle cx="271" cy="165" r="90" fill="url(#sun)" />
            <g stroke="var(--clay)" strokeWidth="2" strokeLinecap="round">
                <path d="M271 60V43m-40 25-6-15m-30 36-10-11m126-10 6-15m30 36 10-11" />
            </g>
            <g stroke="var(--link)" strokeWidth="3" strokeLinecap="round">
                <path d="M95 119q8-1 12 5 3-9 14-11m-64 49q7-2 13 3 3-9 12-11m274-47q11-2 17 8 2-12 17-18m3 35q6-3 11 3 4-10 12-10" />
            </g>
            <use href="#spark" x="139" y="72" fill="var(--blue)" />
            <use href="#spark" x="459" y="168" fill="var(--clay)" />
            <use href="#page" />
            <use href="#page" transform="translate(540 0) scale(-1 1)" />
            <path
                d="M145 298q67 11 79 23l-53 18-49 41 1-24-29-8Z"
                fill="var(--clay)"
            />
            <path
                d="m220 320-48 21-50 39 1-24-29-8 47-32Z"
                fill="var(--ink)"
                opacity=".24"
            />
            <path
                d="M75 244c48-41 76-47 95-60l26-25 20 3 22-4 9 8 20 11 41-12 62 22 74 55-176 66Z"
                fill="#a6bfff"
            />
            <path
                d="m86 231 49-32 33-44 21 6 17 18 39 13 55 21 42 32-210 14Z"
                fill="#608cff"
            />
            <path d="M171 158l-21 36-32 24 67-24 17-17Z" fill="#85a7ff" />
            <path
                d="M233 220c21-17 38-9 51-27l14-19 18-6 30-29 23 8 17 35 32 29 21 25-126 19Z"
                fill="var(--blue)"
            />
            <path d="m345 141-1 29-25 27-27 6 27-23 3-12Z" fill="#5587ff" />
            <path
                d="M85 241l112-32 137 2 121 31c-41 26-146 24-185 94C234 276 151 286 85 241Z"
                fill="#c1d7ff"
            />
            <path
                d="M167 231h71m-46 16h87m61-24h-43m37 32h-59m5 29h-51m45-16h-36"
                stroke="var(--paper)"
                strokeWidth="4"
                strokeLinecap="round"
            />
            <path d="M85 241q45-69 123-21l21 2-87 28Z" fill="var(--blue)" />
            <path d="M455 242q-47-60-87-43l-22 15-39 6 58 13Z" fill="#163dae" />
            <path
                d="M265 327c-29-68-137-38-180-86C167 221 257 268 265 327Z"
                fill="#112965"
            />
            <path
                d="M270 335c25-65 128-51 185-93-32-12-101 3-131 20-31 16-48 36-54 73Z"
                fill="#234aa8"
            />
            <path
                d="M273 330q49-77 156-117l29 29c-86 44-143 32-185 88Z"
                fill="#143078"
            />
            <use href="#tree" transform="translate(143 248) scale(1.45)" />
            <use href="#tree" transform="translate(178 247) scale(.82)" />
            <use href="#tree" transform="translate(396 245) scale(1.16)" />
            <path
                fill="var(--paper)"
                d="M254 243h42l-8 8h-22zm21-4v-32l-17 32zm4 0v-25l12 25Z"
            />
        </svg>
    );
}
