import React from 'react';
import { Composition, Still, continueRender, delayRender, staticFile } from 'remotion';
import data from '../scenes.json';
import theme from '../theme.json';
import { buildCut, totalFrames } from './timeline.js';
import { Cut, Poster } from './Cut.jsx';

// Load the bundled font once before any frame renders.
const handle = typeof window !== 'undefined' ? delayRender('font') : null;
if (typeof window !== 'undefined') {
  const face = new FontFace(theme.font.family, `url(${staticFile(theme.font.file)}) format('woff2')`, { weight: '200 800' });
  face.load().then((f) => { document.fonts.add(f); continueRender(handle); }).catch(() => continueRender(handle));
}

export const Root = () => {
  const main = buildCut(data, 'main');
  const highlights = buildCut(data, 'highlights');
  const vertical = buildCut(data, 'vertical');
  return (
    <>
      <Composition id="Main" component={Cut} durationInFrames={totalFrames(main)} fps={data.fps} width={1920} height={1080} defaultProps={{ cut: 'main' }} />
      <Composition id="Highlights" component={Cut} durationInFrames={totalFrames(highlights)} fps={data.fps} width={1920} height={1080} defaultProps={{ cut: 'highlights' }} />
      <Composition id="Vertical" component={Cut} durationInFrames={totalFrames(vertical)} fps={data.fps} width={1080} height={1920} defaultProps={{ cut: 'vertical' }} />
      <Still id="Poster" component={Poster} width={1920} height={1080} />
    </>
  );
};
