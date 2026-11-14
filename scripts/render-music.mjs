/**
 * The site's background music, rendered from the design.
 *
 * The Claude Design project has no audio file. Its homepage plays music by
 * synthesising it in the browser (Home.dc.html, startMusic/schedule): four
 * seventh chords, one every four seconds, on triangle-wave pads, with a sine
 * arpeggio over them, all through a 1100 Hz low-pass. This renders that same
 * synth, note for note, into a file — so the site can play it from a plain
 * <audio preload="none"> that downloads nothing until somebody asks for it,
 * instead of building an audio graph on every page.
 *
 * SEAMLESS: the pattern repeats every 16 s (4 bars of 4 s). Pads ring for
 * 5.5 s, so each bar's tail runs into the next. Rendering from a steady state
 * — bars from t=0, keeping [16 s, 48 s) — means the tail that is cut off at
 * the end is exactly the tail heard at the start, and the loop has no seam.
 *
 * Usage:  node scripts/render-music.mjs <out.wav>
 * Then:   lame (see docs in resources/media/README.md) to a 96 kbps mono MP3.
 *
 * Nothing here runs on the server. The output is committed.
 */
import { writeFileSync } from 'node:fs';

const RATE = 44100;
const BAR = 4;                 // seconds per chord
const PERIOD = 4 * BAR;        // the progression repeats every 16 s
const KEEP_FROM = PERIOD;      // steady state starts once bar 0's tail has played
const KEEP_SECONDS = 2 * PERIOD;
const TOTAL = KEEP_FROM + KEEP_SECONDS + 8;

// Home.dc.html's chords, in Hz: Fmaj7, Am7, Dm7, Cmaj7.
const CHORDS = [
    [174.61, 220, 261.63, 329.63],
    [220, 261.63, 329.63, 392],
    [146.83, 220, 261.63, 349.23],
    [130.81, 196, 246.94, 329.63],
];

const buffer = new Float64Array(Math.ceil(TOTAL * RATE));

/** Band-limited triangle: odd harmonics at 1/n², alternating sign. */
function triangle(phase, freq) {
    let sum = 0;
    for (let n = 1, k = 0; n * freq < RATE / 2 - 1000; n += 2, k++) {
        sum += (k % 2 ? -1 : 1) * Math.sin(n * phase) / (n * n);
    }
    return sum * 8 / (Math.PI * Math.PI);
}

/**
 * note(f, t, d, v, type, att) exactly as the design: gain 0 at t, a linear
 * ramp to v by t+att, a linear ramp back to 0 by t+d.
 */
function note(freq, start, duration, level, type, attack) {
    const from = Math.floor(start * RATE);
    const to = Math.min(buffer.length, Math.ceil((start + duration) * RATE));

    for (let i = from; i < to; i++) {
        const t = i / RATE - start;
        const gain = t < attack
            ? level * (t / attack)
            : level * Math.max(0, 1 - (t - attack) / (duration - attack));
        const phase = 2 * Math.PI * freq * t;
        buffer[i] += gain * (type === 'sine' ? Math.sin(phase) : triangle(phase, freq));
    }
}

const bars = Math.ceil(TOTAL / BAR);
for (let bar = 0; bar < bars; bar++) {
    const t = bar * BAR;
    const chord = CHORDS[bar % 4];

    chord.forEach((f) => note(f, t, 5.5, 0.05, 'triangle', 1.4));
    [0, 1, 2, 3].forEach((i) => note(chord[(i * 2 + bar) % 4] * 2, t + i + 0.5, 1.8, 0.03, 'sine', 0.03));
}

// The design's bus: a BiquadFilterNode, lowpass, 1100 Hz, Q at its default
// of 1 — which Web Audio reads in dB for a low-pass (≈1.122 linear).
function lowpass(samples, cutoff, qDb) {
    const q = Math.pow(10, qDb / 20);
    const w0 = 2 * Math.PI * cutoff / RATE;
    const alpha = Math.sin(w0) / (2 * q);
    const cos = Math.cos(w0);
    const a0 = 1 + alpha;
    const b0 = (1 - cos) / 2 / a0, b1 = (1 - cos) / a0, b2 = (1 - cos) / 2 / a0;
    const a1 = -2 * cos / a0, a2 = (1 - alpha) / a0;
    let x1 = 0, x2 = 0, y1 = 0, y2 = 0;

    for (let i = 0; i < samples.length; i++) {
        const x = samples[i];
        const y = b0 * x + b1 * x1 + b2 * x2 - a1 * y1 - a2 * y2;
        x2 = x1; x1 = x; y2 = y1; y1 = y;
        samples[i] = y;
    }
}

lowpass(buffer, 1100, 1);

const keep = buffer.subarray(KEEP_FROM * RATE, (KEEP_FROM + KEEP_SECONDS) * RATE);

// Peak at about -15 dBFS: background, under a conversation, as the design
// intended. The quietness is IN the file, not set by the page: iPhones
// ignore an <audio>'s volume and play at the phone's own, so a file that
// relied on volume = 0.35 would be three times as loud there as anywhere
// else. (-6 dB, times 0.35.)
let peak = 0;
for (const s of keep) peak = Math.max(peak, Math.abs(s));
const scale = Math.pow(10, -6 / 20) * 0.35 / peak;

const pcm = Buffer.alloc(keep.length * 2);
keep.forEach((s, i) => pcm.writeInt16LE(Math.max(-32768, Math.min(32767, Math.round(s * scale * 32767))), i * 2));

const header = Buffer.alloc(44);
header.write('RIFF', 0); header.writeUInt32LE(36 + pcm.length, 4); header.write('WAVE', 8);
header.write('fmt ', 12); header.writeUInt32LE(16, 16); header.writeUInt16LE(1, 20); header.writeUInt16LE(1, 22);
header.writeUInt32LE(RATE, 24); header.writeUInt32LE(RATE * 2, 28); header.writeUInt16LE(2, 32); header.writeUInt16LE(16, 34);
header.write('data', 36); header.writeUInt32LE(pcm.length, 40);

const out = process.argv[2];
if (!out) {
    console.error('usage: node scripts/render-music.mjs <out.wav>');
    process.exit(1);
}
writeFileSync(out, Buffer.concat([header, pcm]));
console.log(`wrote ${out}: ${KEEP_SECONDS}s mono ${RATE} Hz, peak scaled by ${scale.toFixed(2)}`);
