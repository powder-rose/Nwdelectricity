import type { Node } from '@tiptap/pm/model';
import type { EditorState } from '@tiptap/pm/state';
import { closeHistory } from '@tiptap/pm/history';

export type Photo = { id: string; alt: string; width: number; height: number };
export type Suggestion = {
  photo: Photo;
  after: number;
  section: string;
  excerpt: string;
  score: number;
};
export const srcFor = (p: Photo) => '/redaktsiya/image.php?id=' + p.id.slice(0, 32);
const stems = [
  /^тепловиз|^термограф/,
  /^изоляц/,
  /^сопротивл/,
  /^автомат/,
  /^выключател/,
  /^заземл/,
  /^кабел/,
  /^молниезащит/,
  /^электрощит|^щит/,
  /^узо$/,
  /^трансформатор/,
  /^розет/,
];
const ignore =
  /^(?:осмотр|измер|провер|испыт|обслед|выпол|прове|объект|работ|фото|сним|спец|оборуд|распред|технич|электрообор|систем|после|перед|через|котор|также|можно|электрич|прибор|использ|необход|помощ|сдела|обеспеч)/;

function tokens(text: string) {
  const values = new Set<string>();
  for (const word of text
    .toLowerCase()
    .replace(/ё/g, 'е')
    .split(/[^а-яa-z0-9]+/)) {
    const index = stems.findIndex((s) => s.test(word));
    if (index >= 0) values.add('@' + index);
    else if (word.length >= 5 && !ignore.test(word))
      values.add(word.slice(0, 5));
  }
  return values;
}
const genericPanel = [...tokens('электрощит')][0];

function overlap(caption: Set<string>, words: Set<string>) {
  let score = 0;
  for (const term of caption) {
    if (words.has(term))
      score += term.startsWith('@') && term !== genericPanel ? 3 : 1;
  }
  return score;
}
export function matchScore(alt: string, text: string) {
  return overlap(tokens(alt), tokens(text));
}

export function usedPhotos(doc: Node) {
  const used = new Set<string>();
  doc.descendants((node) => {
    if (node.type.name === 'image') {
      const match = String(node.attrs.src).match(
        /\/redaktsiya\/image\.php\?id=([a-f0-9]{32})(?:[&#]|$)/,
      );
      if (match) used.add(match[1]);
    }
  });
  return used;
}

export function propose(doc: Node, catalog: Photo[]): Suggestion[] {
  const used = usedPhotos(doc);
  const choices: (Suggestion & { group: number })[] = [];
  const candidates = catalog
    .filter((p) => !used.has(p.id.slice(0, 32)))
    .map((photo) => ({ photo, terms: tokens(photo.alt) }));
  let group = 0,
    heading = '';
  let headingTerms = tokens('');
  const illustrated = new Set<number>();
  doc.forEach((node, offset) => {
    if (node.type.name === 'heading') {
      group++;
      heading = node.textContent.trim();
      headingTerms = tokens(heading);
    } else if (node.type.name === 'image') illustrated.add(group);
    else if (node.type.name === 'paragraph' && node.textContent.trim()) {
      const excerpt = node.textContent.trim().slice(0, 120);
      const paragraphTerms = tokens(node.textContent);
      for (const { photo, terms } of candidates) {
        const body = overlap(terms, paragraphTerms);
        const title = overlap(terms, headingTerms);
        if (Math.max(body, title) < 2) continue;
        choices.push({
          group,
          photo,
          score: 2 * title + body,
          after: offset + node.nodeSize,
          section: heading || 'Вступление',
          excerpt,
        });
      }
    }
  });
  const result: Suggestion[] = [];
  for (const choice of choices.sort(
    (a, b) => b.score - a.score || a.after - b.after,
  )) {
    if (illustrated.has(choice.group) || used.has(choice.photo.id.slice(0, 32))) continue;
    result.push(choice);
    illustrated.add(choice.group);
    used.add(choice.photo.id.slice(0, 32));
    if (result.length === 8) break;
  }
  return result.sort((a, b) => a.after - b.after);
}

export function insertPhotos(state: EditorState, choices: Suggestion[]) {
  const tr = closeHistory(state.tr);
  const seen = usedPhotos(state.doc);
  for (const { photo, after } of [...choices].sort(
    (a, b) => b.after - a.after,
  )) {
    const pos = state.doc.resolve(after);
    if (
      pos.depth ||
      pos.nodeBefore?.type.name !== 'paragraph' ||
      seen.has(photo.id.slice(0, 32)) ||
      !photo.alt.trim()
    )
      throw new Error('Проверьте абзац и описание фотографии.');
    seen.add(photo.id.slice(0, 32));
    tr.insert(
      after,
      state.schema.nodes.image.create({
        src: srcFor(photo),
        alt: photo.alt.trim(),
        width: photo.width,
        height: photo.height,
      }),
    );
  }
  return tr;
}

export function semanticInput(doc: Node, catalog: Photo[]) {
  const used = usedPhotos(doc);
  const candidates = catalog.filter((p) => !used.has(p.id.slice(0, 32)));
  const groups: {
    heading: string;
    excerpt: string;
    after: number;
    illustrated: boolean;
  }[] = [];
  const add = (heading: string) =>
    groups.push({
      heading: heading.trim().slice(0, 120) || 'Вступление',
      excerpt: '',
      after: 0,
      illustrated: false,
    });
  add('');
  doc.forEach((node, offset) => {
    const current = groups[groups.length - 1];
    if (node.type.name === 'heading') add(node.textContent);
    else if (node.type.name === 'image') current.illustrated = true;
    else if (
      node.type.name === 'paragraph' &&
      !current.after &&
      node.textContent.trim()
    ) {
      current.excerpt = node.textContent.trim().slice(0, 220);
      current.after = offset + node.nodeSize;
    }
  });
  const targets = groups.filter((g) => !g.illustrated && g.after).slice(0, 24);
  const subjects = targets.map((t) => tokens(t.heading + ' ' + t.excerpt));
  const photos = candidates
    .map((photo) => {
      const alt = tokens(photo.alt);
      return {
        photo,
        score: Math.max(0, ...subjects.map((t) => overlap(alt, t))),
      };
    })
    .sort((a, b) => b.score - a.score)
    .slice(0, 60)
    .map((i) => i.photo);
  return { targets, photos };
}

export function semanticPlan(
  input: ReturnType<typeof semanticInput>,
  pairs: { section: number; photo: number }[],
): Suggestion[] {
  return pairs
    .map((pair) => {
      const { heading, excerpt, after } = input.targets[pair.section];
      return {
        section: heading,
        excerpt,
        after,
        photo: input.photos[pair.photo],
        score: 0,
      };
    })
    .sort((a, b) => a.after - b.after);
}
