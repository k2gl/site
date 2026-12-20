import { parse, postprocess, preprocess } from 'micromark';
import { decodeString } from 'micromark-util-decode-string';
import GithubSlugger from 'github-slugger';
import { Marked } from 'marked';

/** Preserve the README text while resolving repository-relative destinations.
 * @param {string} markdown
 * @param {string} repository
 */
export function rewriteRepositoryLinks(markdown, repository) {
  /** @type {{ start: number, end: number, value: string }[]} */
  const replacements = [];
  let imageDepth = 0;

  for (const [kind, token] of postprocess(parse().document().write(preprocess()(markdown, undefined, true)))) {
    if (token.type === 'image') imageDepth += kind === 'enter' ? 1 : -1;
    if (kind !== 'enter' || !['resourceDestinationString', 'definitionDestinationString'].includes(token.type)) continue;
    const { offset: start } = token.start;
    const { offset: end } = token.end;
    if (start === undefined || end === undefined) continue;

    const href = decodeString(markdown.slice(start, end));
    if (!href || /^(?:[a-z][a-z\d+.-]*:|\/\/|#)/i.test(href)) continue;
    const image = imageDepth > 0 || /\.(?:png|jpe?g|gif|svg|webp|avif|ico)(?:[?#]|$)/i.test(href);
    const base = image
      ? `https://raw.githubusercontent.com/${repository}/main/`
      : `https://github.com/${repository}/blob/main/`;
    const value = new URL(href.replace(/^\//, ''), base).href.replace(/[()]/g, (char) => char === '(' ? '%28' : '%29');
    replacements.push({ start, end, value });
  }

  for (const { start, end, value } of replacements.reverse()) {
    markdown = markdown.slice(0, start) + value + markdown.slice(end);
  }
  return markdown;
}

/** GitHub-style heading IDs keep README fragment links working on HTML pages.
 * @param {string} markdown
 */
export function renderReadme(markdown) {
  const slugger = new GithubSlugger();
  const renderer = new Marked({
    renderer: {
      heading({ tokens, depth }) {
        const text = decodeString(this.parser.parseInline(tokens, this.parser.textRenderer));
        const id = slugger.slug(text).replace(/&/g, '&amp;').replace(/"/g, '&quot;');
        return `<h${depth} id="${id}">${this.parser.parseInline(tokens)}</h${depth}>\n`;
      },
    },
  });
  return renderer.parse(markdown, { async: false });
}
