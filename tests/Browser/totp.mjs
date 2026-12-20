import { createHmac } from 'node:crypto';

export function totp(secret) {
    const bits = [...secret]
        .map((ch) =>
            'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'
                .indexOf(ch)
                .toString(2)
                .padStart(5, '0'),
        )
        .join('');
    const key = Buffer.from(
        bits.match(/.{8}/g).map((byte) => parseInt(byte, 2)),
    );
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
    const digest = createHmac('sha1', key).update(counter).digest();
    return String(
        (digest.readUInt32BE(digest[19] & 15) & 0x7fffffff) % 1e6,
    ).padStart(6, '0');
}
