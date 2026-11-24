// Shared timing logic (used by the Remotion compositions and by the SRT / script generators).

/** Returns the scenes of a cut with start/duration in frames. cut = 'main' | 'highlights' | 'vertical'. */
export function buildCut(data, cut = 'main') {
  const fps = data.fps;
  const byId = Object.fromEntries(data.scenes.map((s) => [s.id, s]));
  const list = cut === 'main'
    ? data.scenes.map((s) => ({ scene: s, duration: s.duration }))
    : data.cuts[cut].map((c) => ({ scene: { ...byId[c.id], ...(c.focus ? { focus: c.focus } : {}) }, duration: c.duration }));
  let start = 0;
  return list.map(({ scene, duration }) => {
    const frames = Math.round(duration * fps);
    const item = { scene, start, frames, seconds: duration };
    start += frames;
    return item;
  });
}

export const totalFrames = (items) => items.reduce((n, i) => n + i.frames, 0);

export function timecode(frames, fps, srt = false) {
  const ms = Math.round((frames / fps) * 1000);
  const h = Math.floor(ms / 3600000), m = Math.floor((ms % 3600000) / 60000), s = Math.floor((ms % 60000) / 1000), r = ms % 1000;
  const pad = (n, l = 2) => String(n).padStart(l, '0');
  return srt ? `${pad(h)}:${pad(m)}:${pad(s)},${pad(r, 3)}` : `${m}:${pad(s)}`;
}
