import React from 'react';
import {
  AbsoluteFill, Freeze, Img, OffthreadVideo, Sequence, interpolate, spring, staticFile, useCurrentFrame, useVideoConfig, Easing,
} from 'remotion';
import data from '../scenes.json';
import theme from '../theme.json';
import clipInfo from '../public/clips/durations.json';
import { buildCut } from './timeline.js';

const C = theme.colors;
const S = theme.sizes;
const FONT = `${theme.font.family}, 'Segoe UI', sans-serif`;
const easeInOut = Easing.bezier(0.45, 0, 0.2, 1);
const clamp = { extrapolateLeft: 'clamp', extrapolateRight: 'clamp' };

/* ---------------- Shared visuals ---------------- */

export const PlaneGlyph = ({ size = 48, color = C.blue, style }) => (
  <svg width={size} height={size} viewBox="0 0 24 24" style={style}>
    <path d="M2.2 20.6 22 12 2.2 3.4l-.01 6.69L16.4 12 2.19 13.91z" fill={color} />
  </svg>
);

const Cloud = ({ x, y, s = 1, o = 0.9 }) => (
  <svg style={{ position: 'absolute', left: x, top: y, opacity: o * 0.8, filter: 'blur(1.2px)' }} width={260 * s} height={110 * s} viewBox="0 0 260 110">
    <path d="M40 95c-22 0-36-14-36-31s16-31 36-30c6-19 26-32 48-28 10-17 32-25 52-17 18 7 28 22 28 38 4-1 9-2 13-2 26 0 44 16 44 36s-16 34-40 34z" fill="#fff" />
  </svg>
);

export const Sky = ({ drift = true }) => {
  const f = useCurrentFrame();
  const { width, height } = useVideoConfig();
  const d = drift ? f * 0.35 : 0;
  return (
    <AbsoluteFill style={{ background: `linear-gradient(180deg, ${C.bgTop} 0%, ${C.bgBottom} 100%)` }}>
      <AbsoluteFill style={{ background: `radial-gradient(circle at 80% 10%, rgba(90,180,255,.22), transparent 45%), radial-gradient(circle at 10% 90%, rgba(47,111,237,.10), transparent 40%)` }} />
      <Cloud x={((width * 0.08 + d) % (width + 300)) - 150} y={height * 0.12} s={1.1} o={0.95} />
      <Cloud x={((width * 0.62 + d * 0.6) % (width + 300)) - 150} y={height * 0.07} s={0.7} o={0.8} />
      <Cloud x={((width * 0.35 + d * 0.8) % (width + 300)) - 150} y={height * 0.78} s={0.9} o={0.7} />
      <Cloud x={((width * 0.85 + d * 0.45) % (width + 300)) - 150} y={height * 0.66} s={0.6} o={0.75} />
    </AbsoluteFill>
  );
};

const Logo = ({ size }) => <Img src={staticFile(theme.logo)} style={{ width: size, height: size, objectFit: 'contain', filter: 'drop-shadow(0 16px 30px rgba(47,111,237,.35))' }} />;

/** Point on a cubic bezier and its angle. */
function bezier(p, t) {
  const [a, b, c, d] = p;
  const mt = 1 - t;
  const x = mt ** 3 * a[0] + 3 * mt * mt * t * b[0] + 3 * mt * t * t * c[0] + t ** 3 * d[0];
  const y = mt ** 3 * a[1] + 3 * mt * mt * t * b[1] + 3 * mt * t * t * c[1] + t ** 3 * d[1];
  const dx = 3 * mt * mt * (b[0] - a[0]) + 6 * mt * t * (c[0] - b[0]) + 3 * t * t * (d[0] - c[0]);
  const dy = 3 * mt * mt * (b[1] - a[1]) + 6 * mt * t * (c[1] - b[1]) + 3 * t * t * (d[1] - c[1]);
  return { x, y, angle: (Math.atan2(dy, dx) * 180) / Math.PI };
}

/** Dashed route line that draws itself, with a plane flying along it. */
const Route = ({ pts, from, to, planeSize = 54, lineFrom, color = C.blue }) => {
  const f = useCurrentFrame();
  const t = interpolate(f, [from, to], [0, 1], { ...clamp, easing: easeInOut });
  const draw = interpolate(f, [lineFrom ?? from, to], [0, 1], { ...clamp, easing: easeInOut });
  const [a, b, c, d] = pts;
  const path = `M${a[0]},${a[1]} C${b[0]},${b[1]} ${c[0]},${c[1]} ${d[0]},${d[1]}`;
  const p = bezier(pts, t);
  const { width, height } = useVideoConfig();
  return (
    <AbsoluteFill>
      <svg width={width} height={height} style={{ position: 'absolute', inset: 0 }}>
        <defs>
          <mask id={`m${from}`}><path d={path} stroke="#fff" strokeWidth="10" fill="none" pathLength="1" strokeDasharray="1" strokeDashoffset={1 - draw} /></mask>
        </defs>
        <path d={path} stroke={C.sky} strokeWidth="4" strokeDasharray="14 14" fill="none" mask={`url(#m${from})`} strokeLinecap="round" />
      </svg>
      {t > 0 && t < 1 && (
        <div style={{ position: 'absolute', left: p.x - planeSize / 2, top: p.y - planeSize / 2, transform: `rotate(${p.angle}deg)` }}>
          <PlaneGlyph size={planeSize} color={color} style={{ filter: 'drop-shadow(0 8px 14px rgba(47,111,237,.35))' }} />
        </div>
      )}
    </AbsoluteFill>
  );
};

/* ---------------- Footage ---------------- */

/** One recorded clip, frozen on its last frame if the slot is longer than the recording. */
const Clip = ({ src, from = 0 }) => {
  const f = useCurrentFrame();
  const { fps } = useVideoConfig();
  const info = clipInfo[src];
  const startFrom = Math.round(from * fps);
  const avail = info ? Math.floor(info.seconds * fps) - startFrom - 2 : Infinity;
  const video = <OffthreadVideo src={staticFile(src)} startFrom={startFrom} muted style={{ width: '100%', height: '100%' }} />;
  return f >= avail ? <Freeze frame={Math.max(0, avail - 1)}>{video}</Freeze> : video;
};

/** Clips played one after another with a short cross-fade, plus eased zoom/pan moves. */
const ClipStack = ({ clips, frames, zoom = [], w, h }) => {
  const f = useCurrentFrame();
  const { fps } = useVideoConfig();
  const fixed = clips.reduce((n, c) => n + (c.duration ? Math.round(c.duration * fps) : 0), 0);
  const flexible = clips.filter((c) => !c.duration).length;
  const rest = flexible ? Math.max(fps, Math.floor((frames - fixed) / flexible)) : 0;
  let start = 0;
  const parts = clips.map((c) => { const len = c.duration ? Math.round(c.duration * fps) : rest; const p = { ...c, start, len }; start += len; return p; });
  // zoom
  let scale = 1, ox = w / 2, oy = h / 2;
  for (const z of zoom) {
    const a = Math.round(z.at * fps), hold = Math.round((z.hold ?? 2) * fps), ramp = Math.round(0.7 * fps);
    const k = interpolate(f, [a, a + ramp, a + ramp + hold, a + 2 * ramp + hold], [0, 1, 1, 0], { ...clamp, easing: easeInOut });
    if (k > 0) { scale = 1 + (z.scale - 1) * k; ox = (z.x / 1920) * w; oy = (z.y / 1080) * h; }
  }
  return (
    <AbsoluteFill style={{ overflow: 'hidden', background: C.bgBottom }}>
      <AbsoluteFill style={{ transform: `scale(${scale})`, transformOrigin: `${ox}px ${oy}px` }}>
        {parts.map((p, i) => (
          <Sequence key={i} from={p.start} durationInFrames={p.len + (i < parts.length - 1 ? 8 : 0)} layout="none">
            <AbsoluteFill style={{ opacity: i === 0 ? 1 : interpolate(f - p.start, [0, 8], [0, 1], clamp) }}>
              <Clip src={p.src} from={p.from} />
            </AbsoluteFill>
          </Sequence>
        ))}
      </AbsoluteFill>
    </AbsoluteFill>
  );
};

/** Clean browser frame (decorative address only). */
const BrowserFrame = ({ x, y, w, h, children, enter = 0 }) => {
  const bar = Math.round(w * 0.023);
  return (
    <div style={{
      position: 'absolute', left: x, top: y, width: w, height: h + bar, borderRadius: 18, overflow: 'hidden', background: '#fff',
      boxShadow: '0 40px 90px rgba(15,31,61,.18), 0 8px 24px rgba(47,111,237,.12), 0 0 0 1px rgba(15,31,61,.06)',
      transform: `translateY(${(1 - enter) * 40}px) scale(${0.97 + enter * 0.03})`, opacity: enter,
    }}>
      <div style={{ height: bar, background: 'linear-gradient(180deg,#fbfdff,#f0f6ff)', display: 'flex', alignItems: 'center', gap: bar * 0.28, padding: `0 ${bar * 0.6}px`, borderBottom: '1px solid #e4ecf8' }}>
        {['#ff6b6b', '#ffc23d', '#3ecf6e'].map((c) => <span key={c} style={{ width: bar * 0.32, height: bar * 0.32, borderRadius: '50%', background: c, opacity: 0.85 }} />)}
        <div style={{ marginLeft: bar * 0.8, flex: '0 0 32%', height: bar * 0.58, borderRadius: bar, background: '#fff', border: '1px solid #e1e9f6', display: 'flex', alignItems: 'center', paddingLeft: bar * 0.5, fontFamily: FONT, fontSize: bar * 0.38, color: C.inkSoft, fontWeight: 600 }}>
          <span style={{ color: C.green, marginRight: bar * 0.25 }}>●</span>{theme.frameUrl}
        </div>
      </div>
      <div style={{ position: 'relative', width: w, height: h }}>{children}</div>
    </div>
  );
};

/* ---------------- Text ---------------- */

const dotColor = (d) => ({ green: C.green, amber: C.amber, red: C.red }[d] || C.blue);

const Chip = ({ chip, appear, size }) => {
  const f = useCurrentFrame();
  const { fps } = useVideoConfig();
  const s = spring({ frame: f - appear, fps, config: { damping: 14, stiffness: 160 } });
  const c = typeof chip === 'string' ? { text: chip } : chip;
  return (
    <span style={{
      display: 'inline-flex', alignItems: 'center', gap: 10, padding: `${size * 0.32}px ${size * 0.66}px`, borderRadius: 999,
      background: 'linear-gradient(180deg,#f3f8ff,#e9f2ff)', border: '1.5px solid #cfe0fb', color: C.blueDeep, fontWeight: 700, fontSize: size,
      transform: `scale(${0.6 + 0.4 * s}) translateY(${(1 - s) * 10}px)`, opacity: Math.min(1, s * 1.4), whiteSpace: 'nowrap',
    }}>
      {c.dot ? <span style={{ width: size * 0.42, height: size * 0.42, borderRadius: '50%', background: dotColor(c.dot), boxShadow: `0 0 0 4px ${dotColor(c.dot)}22` }} /> : null}
      {c.text}
    </span>
  );
};

const TextCard = ({ scene, frames, pos = 'bl', compact = false, width }) => {
  const f = useCurrentFrame();
  const { fps } = useVideoConfig();
  const inAt = Math.round(0.3 * fps), outAt = frames - Math.round(0.45 * fps);
  const k = interpolate(f, [inAt, inAt + 13, outAt, outAt + 10], [0, 1, 1, 0], { ...clamp, easing: Easing.out(Easing.cubic) });
  const m = S.margin;
  const place = {
    bl: { left: m, bottom: m * 0.75 }, br: { right: m, bottom: m * 0.75 }, tl: { left: m, top: m * 1.05 }, tr: { right: m, top: m * 1.05 },
    center: { left: '50%', bottom: m * 0.75, transform: 'translateX(-50%)' },
  }[pos] || {};
  const hs = compact ? 64 : S.headline;
  return (
    <div style={{ position: 'absolute', ...place, width: width ?? 860, fontFamily: FONT, opacity: k }}>
      <div style={{
        transform: `translateY(${(1 - k) * 26}px)`, background: 'rgba(255,255,255,.95)', borderRadius: 30, padding: '30px 40px 34px',
        boxShadow: '0 30px 70px rgba(15,31,61,.20), 0 0 0 1px rgba(47,111,237,.08)', backdropFilter: 'blur(8px)',
      }}>
        {scene.step ? (
          <div style={{ display: 'inline-flex', alignItems: 'center', gap: 10, fontSize: S.step, fontWeight: 800, letterSpacing: 1.2, textTransform: 'uppercase', color: C.blue, marginBottom: 12 }}>
            <PlaneGlyph size={S.step + 4} />{scene.step}
          </div>
        ) : null}
        <div style={{ fontSize: hs, lineHeight: 1.08, fontWeight: 800, color: C.ink, letterSpacing: -1.2 }}>{scene.headline}</div>
        {scene.sub ? <div style={{ fontSize: S.sub, lineHeight: 1.3, color: C.inkSoft, marginTop: 12, fontWeight: 500 }}>{scene.sub}</div> : null}
        {scene.chips && scene.chips.length ? (
          <div style={{ display: 'flex', flexWrap: 'wrap', gap: 12, marginTop: 20 }}>
            {scene.chips.map((c, i) => <Chip key={i} chip={c} appear={inAt + 12 + i * 6} size={S.chip} />)}
          </div>
        ) : null}
      </div>
    </div>
  );
};

/* ---------------- Scenes ---------------- */

const FeatureScene = ({ scene, frames }) => {
  const f = useCurrentFrame();
  const enter = interpolate(f, [0, 14], [0.0, 1], { ...clamp, easing: Easing.out(Easing.cubic) });
  const w = 1728, h = 972; // 90% of 1920x1080
  return (
    <AbsoluteFill>
      <Sky />
      <BrowserFrame x={(1920 - w) / 2} y={(1080 - h - Math.round(w * 0.023)) / 2} w={w} h={h} enter={Math.max(enter, 0.001)}>
        <ClipStack clips={scene.clips} frames={frames} zoom={scene.zoom} w={w} h={h} />
      </BrowserFrame>
      <TextCard scene={scene} frames={frames} pos={scene.card} />
    </AbsoluteFill>
  );
};

const MontageScene = ({ scene, frames }) => {
  const f = useCurrentFrame();
  const { fps } = useVideoConfig();
  const w = 1728, h = 972;
  const k = interpolate(f, [8, 22, frames - 14, frames - 4], [0, 1, 1, 0], { ...clamp, easing: Easing.out(Easing.cubic) });
  return (
    <AbsoluteFill>
      <Sky />
      <BrowserFrame x={(1920 - w) / 2} y={(1080 - h - Math.round(w * 0.023)) / 2} w={w} h={h} enter={1}>
        <ClipStack clips={scene.clips} frames={frames} w={w} h={h} />
      </BrowserFrame>
      <div style={{ position: 'absolute', left: '50%', bottom: 90, transform: `translate(-50%, ${(1 - k) * 30}px)`, opacity: k, fontFamily: FONT }}>
        <div style={{ background: `linear-gradient(120deg, ${C.blue}, ${C.sky})`, color: '#fff', padding: '26px 56px', borderRadius: 999, fontSize: 64, fontWeight: 800, letterSpacing: -1, boxShadow: '0 30px 70px rgba(47,111,237,.45)', whiteSpace: 'nowrap' }}>
          {scene.headline.split(' ').map((word, i) => {
            const a = 10 + i * Math.round(0.35 * fps);
            const o = interpolate(f, [a, a + 8], [0, 1], clamp);
            return <span key={i} style={{ opacity: o, display: 'inline-block', transform: `translateY(${(1 - o) * 14}px)`, marginRight: 18 }}>{word}</span>;
          })}
        </div>
      </div>
    </AbsoluteFill>
  );
};

const BrandScene = ({ scene, frames, outro = false }) => {
  const f = useCurrentFrame();
  const { fps, width, height } = useVideoConfig();
  const vertical = height > width;
  const t0 = outro ? 6 : Math.round(1.1 * fps);
  const logo = spring({ frame: f - t0, fps, config: { damping: 12, stiffness: 120 } });
  const nameIn = interpolate(f, [t0 + 10, t0 + 26], [0, 1], { ...clamp, easing: Easing.out(Easing.cubic) });
  const tagIn = interpolate(f, [t0 + 22, t0 + 40], [0, 1], { ...clamp, easing: Easing.out(Easing.cubic) });
  const out = interpolate(f, [frames - 12, frames], [1, outro ? 1 : 0], clamp);
  const sc = vertical ? 0.86 : 1;
  const route = vertical
    ? [[-80, height * 0.92], [width * 0.3, height * 0.78], [width * 0.7, height * 0.98], [width + 90, height * 0.8]]
    : [[-90, height * 0.97], [width * 0.3, height * 0.8], [width * 0.62, height * 1.02], [width + 100, height * 0.84]];
  const routeIn = outro ? [Math.round(frames * 0.45), frames - 6] : [4, Math.round(2.4 * fps)];
  return (
    <AbsoluteFill style={{ opacity: out }}>
      <Sky />
      <Route pts={route} from={routeIn[0]} to={routeIn[1]} lineFrom={outro ? 0 : routeIn[0]} planeSize={vertical ? 64 : 58} />
      <AbsoluteFill style={{ alignItems: 'center', justifyContent: 'center', flexDirection: 'column', fontFamily: FONT, textAlign: 'center', padding: S.margin }}>
        <div style={{ transform: `scale(${logo * sc})`, marginBottom: 34 }}><Logo size={170} /></div>
        <div style={{ fontSize: vertical ? 82 : 112, fontWeight: 800, color: C.ink, letterSpacing: vertical ? -2 : -3, whiteSpace: 'nowrap', opacity: nameIn, transform: `translateY(${(1 - nameIn) * 24}px)` }}>{data.brand}</div>
        <div style={{ fontSize: (vertical ? 48 : 44), fontWeight: 600, color: C.inkSoft, marginTop: 18, maxWidth: vertical ? 900 : 1300, lineHeight: 1.25, opacity: tagIn, transform: `translateY(${(1 - tagIn) * 20}px)` }}>{data.tagline}</div>
        {outro && data.contactLine ? <div style={{ marginTop: 36, fontSize: 34, fontWeight: 700, color: C.blue, opacity: tagIn }}>{data.contactLine}</div> : null}
      </AbsoluteFill>
    </AbsoluteFill>
  );
};

/** Vertical (9:16) feature scene: zoomed footage in a frame, text below. */
const VerticalFeature = ({ scene, frames }) => {
  const f = useCurrentFrame();
  const enter = interpolate(f, [0, 14], [0, 1], { ...clamp, easing: Easing.out(Easing.cubic) });
  const w = 1000, h = 1180; // tall window onto the page, zoomed on the focus point
  const focus = scene.focus || { x: 960, y: 540 };
  const zs = 1.85; const pageW = w * zs, pageH = (pageW * 1080) / 1920;
  const left = Math.min(0, Math.max(w - pageW, w / 2 - (focus.x / 1920) * pageW));
  const top = Math.min(0, Math.max(h - pageH, h / 2 - (focus.y / 1080) * pageH));
  const drift = interpolate(f, [0, frames], [0, -40], clamp);
  return (
    <AbsoluteFill>
      <Sky />
      <div style={{ position: 'absolute', left: 40, top: 150, width: w, height: h, borderRadius: 34, overflow: 'hidden', background: '#fff', opacity: enter,
        boxShadow: '0 40px 90px rgba(15,31,61,.20)', transform: `translateY(${(1 - enter) * 40}px)` }}>
        <div style={{ position: 'absolute', left: left + drift, top, width: pageW, height: pageH }}>
          <ClipStack clips={scene.clips.slice(0, 1)} frames={frames} w={pageW} h={pageH} />
        </div>
      </div>
      <TextCard scene={{ ...scene, chips: (scene.chips || []).slice(0, 3) }} frames={frames} pos="bl" width={1080 - 2 * 60} compact />
    </AbsoluteFill>
  );
};

/* ---------------- Transition: plane swoosh wipe ---------------- */

const Wipe = ({ at, len }) => {
  const f = useCurrentFrame();
  const { width, height } = useVideoConfig();
  const p = interpolate(f, [at - len / 2, at + len / 2], [0, 1], { ...clamp, easing: easeInOut });
  if (p <= 0 || p >= 1) return null;
  const span = width * 2.2;
  const x = -span + p * (width + span); // panel leading edge travels across the screen
  const y = height * 0.5 + Math.sin(p * Math.PI * 2) * height * 0.06;
  return (
    <AbsoluteFill style={{ pointerEvents: 'none' }}>
      <div style={{ position: 'absolute', top: 0, bottom: 0, left: x, width: span,
        background: `linear-gradient(90deg, rgba(247,251,255,0) 0%, ${C.bgBottom} 18%, #ffffff 50%, ${C.bgTop} 82%, rgba(232,241,252,0) 100%)` }} />
      <div style={{ position: 'absolute', top: y - 2, left: x + span * 0.18, width: span * 0.66, borderTop: `4px dashed ${C.sky}`, opacity: 0.8 }} />
      <div style={{ position: 'absolute', top: y - 36, left: x + span * 0.84 }}>
        <PlaneGlyph size={72} style={{ filter: 'drop-shadow(0 10px 18px rgba(47,111,237,.4))' }} />
      </div>
    </AbsoluteFill>
  );
};

/* ---------------- Cuts ---------------- */

export const Cut = ({ cut }) => {
  const items = buildCut(data, cut);
  const { width, height } = useVideoConfig();
  const vertical = height > width;
  const T = data.transitionFrames;
  return (
    <AbsoluteFill style={{ background: C.bgBottom }}>
      {items.map(({ scene, start, frames }) => (
        <Sequence key={scene.id + start} from={start} durationInFrames={frames}>
          {scene.type === 'intro' ? <BrandScene scene={scene} frames={frames} />
            : scene.type === 'outro' ? <BrandScene scene={scene} frames={frames} outro />
            : vertical ? <VerticalFeature scene={scene} frames={frames} />
            : scene.type === 'montage' ? <MontageScene scene={scene} frames={frames} />
            : <FeatureScene scene={scene} frames={frames} />}
        </Sequence>
      ))}
      {items.slice(1).map(({ start }) => <Wipe key={start} at={start} len={T} />)}
    </AbsoluteFill>
  );
};

export const Poster = () => {
  const dash = data.scenes.find((s) => s.id === 'dashboard');
  return (
    <AbsoluteFill style={{ fontFamily: FONT }}>
      <Sky drift={false} />
      <div style={{ position: 'absolute', right: -260, top: 150, width: 1240, height: 698, borderRadius: 24, overflow: 'hidden', transform: 'perspective(2200px) rotateY(-14deg) rotateX(4deg)', boxShadow: '0 50px 110px rgba(15,31,61,.25)' }}>
        <Freeze frame={Math.round(6 * data.fps)}><Clip src={dash.clips[0].src} from={dash.clips[0].from} /></Freeze>
      </div>
      <div style={{ position: 'absolute', left: S.margin + 20, top: 250, width: 800 }}>
        <Logo size={140} />
        <div style={{ fontSize: 78, fontWeight: 800, color: C.ink, letterSpacing: -2, marginTop: 26, lineHeight: 1, whiteSpace: 'nowrap' }}>{data.brand}</div>
        <div style={{ fontSize: 46, fontWeight: 600, color: C.inkSoft, marginTop: 24, lineHeight: 1.25 }}>{data.tagline}</div>
        <div style={{ display: 'flex', gap: 14, marginTop: 40, flexWrap: 'wrap' }}>
          {['Bookings', 'Payments', 'Payroll', 'Finance'].map((t) => (
            <span key={t} style={{ padding: '10px 24px', borderRadius: 999, background: '#fff', border: '1.5px solid #cfe0fb', color: C.blueDeep, fontWeight: 700, fontSize: 28 }}>{t}</span>
          ))}
        </div>
      </div>
      <Route pts={[[-60, 1000], [500, 860], [900, 1060], [1960, 860]]} from={-1} to={0} lineFrom={-100} />
    </AbsoluteFill>
  );
};
