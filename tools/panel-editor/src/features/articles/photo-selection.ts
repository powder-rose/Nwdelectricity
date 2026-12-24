import type { Node } from '@tiptap/pm/model';
import type { EditorState } from '@tiptap/pm/state';
import { photoLayout, type PhotoLayout } from './photo-layout.ts';
import { closeHistory } from '@tiptap/pm/history';

export type Photo = {
  id: string;
  generated?: boolean;
  alt: string;
  width: number;
  height: number;
  series?: string;
  seriesSize?: number;
  visualPending?: boolean;
  visualUnavailable?: boolean;
};
export type Suggestion = {
  cover?: true;
  photo: Photo;
  after: number;
  section: string;
  excerpt: string;
  score: number;
};
export const srcFor = (p: Photo) =>
  '/redaktsiya/image.php?id=' + p.id.slice(0, 32);
// Terms from NWD's service catalogue are used for matching, never to invent
// a test, a measurement or an action that the image does not show.
const concepts: [RegExp, string][] = [
  [
    /поврежден[а-я]* (?:силов[а-я]* |подземн[а-я]* )?кабел|поиск[а-я]* (?:места )?дефект[а-я]* кабел|трассоискател/,
    '@fault',
  ],
  [/испытани[а-я]* электроустанов|приемо сдаточн/, '@commissioning'],
  [/техническ[а-я]* отчет/, '@report'],
  [/электроизмерительн[а-я]* (?:лаборатор|работ)/, '@laboratory'],
  [/релейн[а-я]* (?:защит|аппарат)|(?:^| )рза(?: |$)/, '@relay'],
  [/чередовани[а-я]* фаз|фазиров|фазоуказател/, '@phasing'],
  [/выключател[а-я]* (?:освещения|света)|клавишн[а-я]* выключател/, '@switch'],
  [
    /(?:распределительн[а-я]* |электрическ[а-я]* |электро)щит(?:а|у|е|ом|ы|ов|ам|ами|ах)?(?: |$)/,
    '@panel',
  ],
  [
    /коммутационн[а-я]* аппарат(?:а|у|е|ом|ы|ов|ам|ами|ах)?(?: |$)/,
    '@switchgear',
  ],
  [/тепловиз|термограф|термограмм/, '@thermal'],
  [/изоляци[а-я]*|мег[ао]?омметр/, '@insulation'],
  [/заземл/, '@earth'],
  [/кабел/, '@cable'],
  [/электролит/, '@electrolyte'],
  [
    /оперативн[а-я]* переключени|бланк[а-я]* переключени|переключени[а-я]* в электроустановк/,
    '@switching',
  ],
  [
    /обслуживани[а-я]* электроустанов|обслуживани[а-я]* электрооборудовани/,
    '@service',
  ],
  [/текущ[а-я]* эксплуатаци/, '@routine'],
  [/однолинейн[а-я]* схем/, '@diagram'],
  [/прибор[а-я]* учет[а-я]* электроэнерги/, '@powerMeter'],
  [
    /инженер[а-я]* электрик|электромонтер|(?:^| )электрик(?:а|и|ов|ам|у|ом|ами)?(?: |$)/,
    '@electrician',
  ],
  [
    /аккумуляторн[а-я]* (?:батаре|установк|электролит)|(?:^| )акб(?: |$)|(?:^| )аккумулятор(?:а|у|ом|ов|ы|ами|ах|е)?(?: |$)/,
    '@battery',
  ],
  [/бесперебойн[а-я]* питани|(?:^| )ибп(?: |$)/, '@ups'],
  [
    /электроизмерени|электрическ[а-я]* измерени|измерительн[а-я]* прибор|электроизмерительн[а-я]* клещ/,
    '@metering',
  ],
  [
    /автоматическ[а-я]* (?:ввод|включен)[а-я]* резерв|(?:^| )авр(?: |$)/,
    '@reserve',
  ],
  [/устройств[а-я]* защитн[а-я]* отключен|(?:^| )узо(?: |$)/, '@rcd'],
  [/импульсн[а-я]* перенапряжен|(?:^| )узип(?: |$)/, '@surge'],
  [/главн[а-я]* распределительн[а-я]* щит|(?:^| )грщ(?: |$)/, '@main'],
  [/вводно распределительн[а-я]* устройств|(?:^| )вру(?: |$)/, '@input'],
  [/главн[а-я]* заземляющ[а-я]* шин|(?:^| )гзш(?: |$)/, '@earthbar'],
  [
    /защитн[а-я]* проводник|металлосвяз|шин[а-я]* (?:pe|ре)(?: |$)/,
    '@continuity',
  ],
  [/фаз[а-я]* (?:нол|нул)|петл[а-я]* коротк[а-я]* замык/, '@loop'],
  [
    /автоматическ[а-я]* выключател|(?:^| )автомат(?:ы|а|ов|ам|ами|е|ом)?(?: |$)/,
    '@breaker',
  ],
  [/молниезащит|молниеотвод|молниеприемник/, '@lightning'],
  [
    /аварийн[а-я]* (?:освещен|светильник)|эвакуационн[а-я]* (?:светильник|освещен)/,
    '@emergency',
  ],
  [
    /(?:указател|знак)[а-я]* (?:эвакуационн[а-я]* выход|направлени[а-я]* эвакуаци)|эвакуационн[а-я]* освещен/,
    '@exitSign',
  ],
];
const stems = [
  /^выключател/,
  /^электрощит|^щит/,
  /^трансформатор/,
  /^розет/,
  /^дифавтомат|^авдт$/,
  /^токоизмерит|^клещ/,
  /^освещен|^светильник|^люксметр/,
  /^проводк|^электропроводк/,
  /^электроинструмент/,
  /^контактор/,
  /^мультиметр/,
  /^счетчик|^электросчетчик/,
  /^клемм/,
  /^рубильник/,
  /^шинопровод/,
];
const ignore =
  /^(?:осмотр|измер|провер|испыт|обслед|выпол|прове|объект|работ|фото|сним|спец|оборуд|распред|технич|электрообор|систем|после|перед|через|котор|также|можно|электрич|прибор|использ|необход|помощ|сдела|обеспеч|сопротивл|значен|должн|подключ|контрол|сотрудник|монтаж|безопас|состояни|устройств|инженер|помещен|порядок|организац|автоматич)/;

// Expand only a term already present in the caption, when the article uses
// the abbreviation. The original catalogue entry is never changed.
const abbreviations: [RegExp, string][] = [
  [/устройств[а-я]* защитн[а-я]* отключения/i, 'УЗО'],
  [/устройств[а-я]* защиты от импульсных перенапряжений/i, 'УЗИП'],
  [/автоматическ[а-я]* (?:ввод[а-я]*|включени[а-я]*) резерва/i, 'АВР'],
  [/вводно[- ]распределительн[а-я]* устройств[а-я]*/i, 'ВРУ'],
  [/главн[а-я]* распределительн[а-я]* щит(?:а|е|ом|у)?(?![а-я])/i, 'ГРЩ'],
  [/главн[а-я]* заземляющ[а-я]* шин[а-я]*/i, 'ГЗШ'],
];
export function forArticle(photo: Photo, context: string): Photo {
  const has = (s: string, word: string) =>
    s
      .toUpperCase()
      .split(/[^А-ЯЁA-Z0-9]+/)
      .includes(word);
  for (const [term, word] of abbreviations) {
    if (!term.test(photo.alt) || has(photo.alt, word) || !has(context, word))
      continue;
    const alt = photo.alt.replace(term, '$& (' + word + ')');
    if (alt.length <= 180) return { ...photo, alt };
  }
  return photo;
}

function tokens(text: string) {
  const values = new Set<string>();
  const source = text
    .toLowerCase()
    .replace(/ё/g, 'е')
    .replace(/[^а-яa-z0-9]+/g, ' ');
  for (const [pattern, term] of concepts) {
    if (pattern.test(source)) values.add(term);
  }
  for (const word of source.split(' ')) {
    const index = stems.findIndex((s) => s.test(word));
    if (index >= 0) values.add('@' + index);
    else if (word.length >= 5 && !ignore.test(word))
      values.add(word.slice(0, 5));
  }
  return values;
}
const weakTerms = tokens('щит выключатель');
const general = new Set([
  '@panel',
  '@laboratory',
  '@commissioning',
  '@report',
  '@electrician',
  '@service',
  '@routine',
  '@metering',
]);
const specific = new Set([
  '@thermal',
  '@electrolyte',
  '@phasing',
  '@loop',
  '@fault',
  '@insulation',
  '@continuity',
  '@emergency',
  '@exitSign',
  '@reserve',
  '@surge',
  '@lightning',
  '@relay',
  '@switch',
]);

// "Изоляция кабеля" needs insulation evidence. A cable alone is insufficient.
function focus(terms: Set<string>) {
  const relevant = [...terms].filter(
    (t) => t.startsWith('@') && !weakTerms.has(t),
  );
  const main = relevant.filter((t) => specific.has(t));
  if (main.length) return main;
  const subjects = relevant.filter((t) => !general.has(t));
  return subjects.length ? subjects : relevant;
}

const captionCache = new WeakMap<Photo, { alt: string; terms: Set<string> }>();
function captionTerms(p: Photo) {
  const cached = captionCache.get(p);
  if (cached && cached.alt === p.alt) return cached.terms;
  const terms = tokens(p.alt);
  // A factual ALT may name the measuring setup without naming the test.
  // Require all the visible cues and keep the original caption unchanged.
  if (
    /измерител(?:ьн[а-яё]* прибор|(?:ь|я|ю|ем|е|и|ей|ями|ям|ях)(?![а-яё]))/i.test(
      p.alt,
    ) &&
    /провод|кабел/i.test(p.alt) &&
    /(?:штыр|электрод)[а-яё]*\s+(?:в|из)\s+(?:грунт|земл)/i.test(p.alt) &&
    !/влажност|кислотност|температур|удельн[а-яё]* сопротивлен/i.test(p.alt)
  )
    terms.add('@earth');
  captionCache.set(p, { alt: p.alt, terms });
  return terms;
}

const weight = (term: string) =>
  term.startsWith('@') && !weakTerms.has(term) ? 3 : 1;
function overlap(caption: Set<string>, words: Set<string>) {
  let score = 0;
  for (const term of caption) {
    if (words.has(term)) score += weight(term);
  }
  return score;
}
export function scorerFor(heading: string, paragraph: string) {
  const title = tokens(heading);
  const words = tokens(paragraph);
  return (value: string | Photo) => {
    const terms =
      typeof value === 'string' ? tokens(value) : captionTerms(value);
    return 2 * overlap(terms, title) + overlap(terms, words);
  };
}
export function matchScore(alt: string, text: string) {
  return scorerFor('', text)(alt);
}

function localId(src: string) {
  return src.match(
    /\/redaktsiya\/image\.php\?id=([a-f0-9]{32})(?:[&#]|$)/,
  )?.[1];
}

export function usedPhotos(doc: Node, cover = '') {
  const used = new Set<string>();
  const add = (url: string) => {
    const id = localId(url);
    if (id) used.add(id);
  };
  add(cover);
  doc.descendants((node) => {
    if (node.type.name === 'image') add(String(node.attrs.src));
  });
  return used;
}

// A series key is the ID of its highest-quality approved shot. If any
// variant is already present, the entire series is occupied in this article.
function representatives(catalog: Photo[], used: Set<string>) {
  const occupied = new Set<string>();
  for (const p of catalog) {
    if (p.series && used.has(p.id.slice(0, 32))) occupied.add(p.series);
  }
  return catalog.filter(
    (p) =>
      !p.visualPending &&
      !p.visualUnavailable &&
      !used.has(p.id.slice(0, 32)) &&
      (!p.series || (p.series === p.id && !occupied.has(p.series))),
  );
}

// Prefer a distinctive action over a shared background. Never infer a
// measurement from a wire's colour, and leave ambiguous subjects ungrouped.
export function photoScene(alt: string) {
  const s = alt
    .toLowerCase()
    .replace(/ё/g, 'е')
    .replace(/[^a-zа-я0-9]+/g, ' ')
    .trim();
  if (/тепловиз|термограф|термограмм/.test(s)) return 'thermal';
  if (
    /токоизмерительн|токов[а-я]* клещ|клещ[а-я]* (?:на |вокруг |для )|измер[а-я]* ток[а-я]* клещ/.test(
      s,
    )
  )
    return 'clamps';
  if (/мег[ао]?омметр|сопротивлен[а-я]* изоляц/.test(s)) return 'insulation';
  if (/мультиметр/.test(s)) return 'multimeter';
  if (
    /динамометр|затяжк|подтягив|обжим|опрессов|отвертк|поврежд|оплав|подгор|обгор|прогор|испытан|проверя|измерени/.test(
      s,
    )
  )
    return '';
  if (
    /шин[а-я]* (?:pe|ре|заземлен)|заземляющ[а-я]* шин|(?:^| )гзш(?: |$)/.test(s)
  )
    return 'earthbar';
  if (
    /(?:^| )(?:провод(?:а|ов|ами|ник[а-я]*)?|кабел[а-я]*|наконечник[а-я]*|жил[а-я]*)(?= |$)/.test(
      s,
    ) &&
    /клемм|контакт|болт|наконечник|шин[а-я]* (?:щит|электро)|зажим[а-я]* (?:автомат|выключател)/.test(
      s,
    )
  )
    return 'terminals';
  if (
    /автоматическ[а-я]* выключател|(?:^| )автомат(?:ов|ы|ами)(?: |$)/.test(s) &&
    !/узо|дифавтомат|узип|защитн[а-я]* отключен/.test(s)
  )
    return 'breakers';
  if (/электросчетчик|счетчик[а-я]* электроэнерг/.test(s)) return 'meter';
  if (/розетк/.test(s)) return 'sockets';
  if (
    /(?:^| )(?:электро)?щит(?:а|е|ом|ы|ов)?(?: |$)/.test(s) &&
    /общий вид|открыт|закрыт/.test(s) &&
    !/контакт|провод|кабел|реле|контактор|узо|рубильник|шин[а-я]* |выключател/.test(
      s,
    )
  )
    return 'panel';
  return '';
}

export function articleScenes(doc: Node, catalog: Photo[], cover = '') {
  const used = usedPhotos(doc, cover);
  const scenes = new Set<string>();
  const remember = (alt: string) => {
    const key = photoScene(alt);
    if (key) scenes.add(key);
  };
  for (const p of catalog) if (used.has(p.id.slice(0, 32))) remember(p.alt);
  doc.descendants((node) => {
    if (node.type.name === 'documentCallout') return false;
    if (node.type.name === 'image' && node.attrs.alt) remember(node.attrs.alt);
  });
  return scenes;
}

export function sameScene(a: Photo, b: Photo) {
  const key = photoScene(a.alt);
  return (
    (a.series || a.id) === (b.series || b.id) ||
    (key !== '' && key === photoScene(b.alt)) ||
    captionKey(a.alt) === captionKey(b.alt)
  );
}

const captionKey = (alt: string) =>
  alt
    .toLowerCase()
    .replace(/ё/g, 'е')
    .replace(/[^a-zа-я0-9]+/g, ' ')
    .trim();

// Keep different captions available for scoring until we know the section.
export function articleCatalog(doc: Node, catalog: Photo[], cover = '') {
  const used = usedPhotos(doc, cover);
  const occupied = articleScenes(doc, catalog, cover);
  const seen = new Set<string>();
  for (const p of catalog)
    if (used.has(p.id.slice(0, 32))) seen.add(captionKey(p.alt));
  doc.descendants((node) => {
    if (node.type.name === 'image' && node.attrs.alt)
      seen.add(captionKey(node.attrs.alt));
  });
  const distinct = representatives(catalog, used);
  if (distinct.some((p) => p.generated))
    distinct.sort((a, b) => Number(!!a.generated) - Number(!!b.generated));
  return distinct.filter((p) => {
    const caption = captionKey(p.alt);
    if (!caption || seen.has(caption) || occupied.has(photoScene(p.alt)))
      return false;
    seen.add(caption);
    return true;
  });
}

type Context = { title?: string; cover?: string };
type Paragraph = { text: string; after: number; terms: Set<string> };
type Section = {
  heading: string;
  parent: string;
  illustrated: boolean;
  paragraphs: Paragraph[];
};

function sectionsOf(doc: Node, layout: PhotoLayout) {
  if (!layout.remaining) return [];
  const sections: Section[] = [];
  let parent = '';
  const add = (heading: string, parent: string): Section => {
    const section = { heading, parent, illustrated: false, paragraphs: [] };
    sections.push(section);
    return section;
  };
  let section = add('', '');
  doc.forEach((node, at) => {
    if (
      layout.documents &&
      at < layout.last &&
      at + node.nodeSize > layout.first
    ) {
      // Do not leak a document's headings, terms or photos into either side.
      if (at + node.nodeSize >= layout.last) {
        parent = '';
        section = add('', '');
      }
      return;
    }
    if (node.type.name === 'heading') {
      const heading = node.textContent.trim();
      const sub = node.attrs.level === 3;
      section = add(heading, sub ? parent : '');
      if (!sub) parent = heading;
    } else if (node.type.name === 'image') {
      section.illustrated = true;
    } else if (node.type.name === 'paragraph') {
      const text = node.textContent.trim();
      if (text && !text.endsWith(':') && layout.allowed(at + node.nodeSize))
        section.paragraphs.push({
          text,
          after: at + node.nodeSize,
          terms: tokens(text),
        });
    } else {
      // Images inside a list or table also illustrate the surrounding section.
      node.descendants((child) => {
        if (child.type.name === 'image') section.illustrated = true;
      });
    }
  });
  const eligible = sections.filter(
    (s) =>
      (!s.illustrated || (!layout.documents && sections.length === 1)) &&
      s.paragraphs.length &&
      !/^(?:\d+[.) ]+)*(?:стоимость|цены|сроки и стоимость|часто задаваемые вопросы|заключение|выводы|список литературы|нормативные документы|квалификационные требования|требования к квалификации|контакты|содержание)(?:\s|$)/i.test(
        s.heading,
      ),
  );
  // A continuous article may have only one heading or none at all.
  // Subdivide long runs of paragraphs when there are too few sections.
  if (
    !layout.documents &&
    eligible.length &&
    eligible.length < layout.remaining
  ) {
    const longest = eligible.reduce((a, b) =>
      a.paragraphs.length > b.paragraphs.length ? a : b,
    );
    const blocks = longest.paragraphs;
    const count = layout.remaining - eligible.length + 1;
    if (
      blocks.length >= count &&
      blocks.length >= (eligible.length === 1 ? 3 : 4)
    ) {
      return eligible.flatMap((section) =>
        section !== longest
          ? [section]
          : Array.from({ length: count }, (_, n) => ({
              ...longest,
              paragraphs: blocks.slice(
                Math.floor((n * blocks.length) / count),
                Math.floor(((n + 1) * blocks.length) / count),
              ),
            })),
      );
    }
  }
  return eligible;
}

// A component inside a panel does not necessarily show the whole panel.
function panelOverview(photo: Photo) {
  return (
    /(?:^|\s)(?:распределительный щит|электрический щит|электрощит)(?![а-яё])/i.test(
      photo.alt,
    ) ||
    /(?:вид|монтаж|осмотр|обслуживание|сборка) (?:открытого |закрытого )?(?:распределительного щита|электрического щита|электрощита)(?![а-яё])/i.test(
      photo.alt,
    )
  );
}

// A shared object alone can be misleading. A cable locator is not a
// cable test, and damaged insulation does not imply a resistance test.
function photoProcedure(photo: Photo, terms: Set<string>) {
  if (terms.has('@fault')) return 'fault';
  if (terms.has('@electrolyte')) return 'electrolyte';
  if (
    terms.has('@insulation') &&
    /мег[ао]?омметр|сопротивлен|измер[яе]/i.test(photo.alt)
  )
    return 'insulationTest';
  // A coloured jacket is visible in many shots that show no insulation test.
  if (
    terms.has('@insulation') &&
    /(?:^|\s)в (?:[а-яё-]+ ){0,3}изоляции(?![а-яё])/i.test(photo.alt)
  )
    return 'jacket';
  if (
    terms.has('@cable') &&
    terms.has('@panel') &&
    /наконечник|болт|шин[а-яё]*/i.test(photo.alt) &&
    !/измер[яе]|испытани/i.test(photo.alt)
  )
    return 'termination';
  if (terms.has('@earth') && /сопротивлен|измер[яе]/i.test(photo.alt))
    return 'earthTest';
  return 'other';
}

function exclusions(topic: string[], paragraph: Paragraph, heading: string) {
  const text = heading + ' ' + paragraph.text;
  return {
    electrolyte: !/электролит|кислотн|щелочн|щёлочн/i.test(text),
    fault:
      !topic.includes('@fault') &&
      !paragraph.terms.has('@fault') &&
      !/поиск[а-яё]* (?:мест[а-яё]* )?(?:поврежден|обрыв)|локализаци[а-яё]* поврежден|трассировк[а-яё]* кабел/i.test(
        text,
      ),
    insulationTest:
      (!topic.includes('@insulation') && !paragraph.terms.has('@insulation')) ||
      (/(?:поврежден|нарушен|разрушен|пробо[йя]|бумажн|пластмассов|резинов)[а-яё]* [^.!?]{0,40}изоляци/i.test(
        text,
      ) &&
        !/сопротивлен[а-яё]* изоляци|мег[ао]?омметр|(?:проверк|измерен|испытан)[а-яё]* изоляци/i.test(
          text,
        )),
    jacket:
      (topic.includes('@insulation') || paragraph.terms.has('@insulation')) &&
      (/мег[ао]?омметр|сопротивлен[а-яё]* изоляци|повреждени[а-яё]* изоляци/i.test(
        text,
      ) ||
        !/цвет[а-яё]* (?:маркировк|изоляци)|расцветк[а-яё]* (?:жил|провод)/i.test(
          text,
        )),
    // A close-up of cable lugs can illustrate a cable article's opening
    // or the actual connection. It cannot illustrate a tunnel or test report.
    termination:
      (heading !== '' || !topic.includes('@cable')) &&
      (/настоящ[а-яё]* инструкци/i.test(paragraph.text) ||
        !/наконечник|оконцеван|заделк[а-яё]* кабел|подключени[а-яё]* (?:силов[а-яё]* )?кабел|кабельн[а-яё]* (?:ввод|соединени)|болтов[а-яё]* соединени|присоединени[а-яё]* [^.!?]{0,20}шин/i.test(
          text,
        )),
    earthTest:
      (!topic.includes('@earth') && !paragraph.terms.has('@earth')) ||
      (/переносн[а-яё]* заземлен|заземляющ[а-яё]* (?:нож|разъединител)|(?:установк|наложен|снят|поврежден)[а-яё]* заземл/i.test(
        text,
      ) &&
        !/сопротивлен[а-яё]* заземл/i.test(text)),
    other: false,
  };
}

type Candidate = { index: number; score: number; paragraph: Paragraph };
type Ranked = {
  heading: string;
  topic: string[];
  best: Paragraph;
  excluded: ReturnType<typeof exclusions>;
  ranked: Candidate[];
};
const matches = (terms: Set<string>, topic: string[]) =>
  topic.some((t) => terms.has(t));

function rankArticle(
  doc: Node,
  catalog: Photo[],
  { title = '', cover = '' }: Context,
) {
  const used = usedPhotos(doc, cover);
  const photos = representatives(catalog, used).filter((p) => p.alt.trim());
  const terms = photos.map(captionTerms);
  const procedures = photos.map((photo, i) => photoProcedure(photo, terms[i]));
  const overview = photos.map(panelOverview);
  const index = new Map<string, number[]>();
  terms.forEach((words, i) => {
    for (const word of words) {
      const ids = index.get(word);
      if (ids) ids.push(i);
      else index.set(word, [i]);
    }
  });
  // Reuse the posting lists across all paragraphs, also for the AI shortlist.
  const scores = (words: Iterable<string>, unit = false) => {
    const values = new Uint16Array(photos.length);
    for (const term of words) {
      const ids = index.get(term);
      if (!ids) continue;
      const points = unit ? 1 : weight(term);
      for (const i of ids) values[i] += points;
    }
    return values;
  };
  const article = tokens(title);
  const articleTopic = focus(article);
  const titleScores = scores(articleTopic, true);
  let titleUsed = false;
  const layout = photoLayout(doc);
  const groups = sectionsOf(doc, layout).map(
    ({ heading, parent, paragraphs }): Ranked => {
      const head = tokens(heading);
      let topic = focus(head);
      if (!topic.length && parent) topic = focus(tokens(parent));
      const subjects = paragraphs.map((p) =>
        focus(p.terms).filter(
          (t) =>
            t !== '@laboratory' &&
            (t !== '@panel' ||
              /(?:распределительн|электрическ)[а-яё]* щит/i.test(p.text)),
        ),
      );
      let inherited = false;
      // A lead often lists other services and a final report in addition to
      // the article's subject. Prefer that subject if the lead confirms it.
      if (
        !heading &&
        articleTopic.length === 1 &&
        paragraphs.some((p) => matches(p.terms, articleTopic))
      ) {
        topic = articleTopic;
        titleUsed = true;
      }
      // Only one generic section can rely on the title alone.
      if (
        !topic.length &&
        !titleUsed &&
        articleTopic.length === 1 &&
        (!heading ||
          /^(?:\d+[.) ]+)*(?:введени|общие (?:сведен|положен)|порядок|как (?:пров|выпол)|этапы|что провер|подготовк)/i.test(
            heading,
          )) &&
        !subjects.some((list) => list.length)
      ) {
        topic = articleTopic;
        inherited = true;
        titleUsed = true;
      }
      const header = scores(heading ? head : article);
      const required = scores(topic, true);
      // A repeated term in the FAQ is rarely the best location for a photo.
      const penalty = [heading, parent].some((h) =>
        /^(?:частые вопросы|часто задаваемые вопросы|вопросы и ответы)/i.test(
          h,
        ),
      )
        ? 35
        : layout.documents && /^образ(?:ец|цы) /i.test(heading)
          ? 12
          : 0;
      const best = new Map<number, Candidate>();
      const explicit =
        topic.length > 0 && paragraphs.some((p) => matches(p.terms, topic));
      let strongest = paragraphs[0],
        strength = -1;
      paragraphs.forEach((paragraph, j) => {
        // When the section names a procedure, prefer a paragraph that actually
        // discusses it over earlier boilerplate sharing incidental details.
        if (explicit && !matches(paragraph.terms, topic)) return;
        const body = scores(paragraph.terms);
        const local = subjects[j];
        const direct = scores(local, true);
        const relevance =
          (matches(paragraph.terms, topic) ? 20 : 0) +
          (matches(paragraph.terms, articleTopic) ? 3 : 0) +
          local.length;
        if (relevance > strength) {
          strongest = paragraph;
          strength = relevance;
        }
        const excluded = exclusions(topic, paragraph, heading);
        const subject = topic.length ? topic : local;
        const panel = subject.length === 1 && subject[0] === '@panel';
        for (let i = 0; i < photos.length; i++) {
          if (excluded[procedures[i]] || (panel && !overview[i])) continue;
          if (topic.length ? !required[i] : !direct[i]) continue;
          const score =
            (topic.length ? (inherited ? 3 : 12) : 6) +
            (photos[i].generated ? -1 : 0) +
            2 * header[i] +
            body[i] +
            4 * direct[i] +
            3 * titleScores[i] -
            penalty;
          if ((best.get(i)?.score ?? -Infinity) < score)
            best.set(i, { index: i, score, paragraph });
        }
      });
      const ranked = [...best.values()].sort(
        (a, b) =>
          b.score - a.score ||
          a.paragraph.after - b.paragraph.after ||
          a.index - b.index,
      );
      const chosen = ranked[0]?.paragraph ?? strongest;
      const label =
        parent && heading && !focus(head).length
          ? parent + ' · ' + heading
          : heading;
      return {
        heading: label || 'Вступление',
        topic: topic.length
          ? topic
          : subjects[paragraphs.indexOf(chosen)].filter(
              (t) => t === '@panel' || !general.has(t),
            ),
        best: chosen,
        excluded: exclusions(topic, chosen, heading),
        ranked,
      };
    },
  );
  // A draft may open or end with the actual document. In that case there
  // is no exterior paragraph to anchor to. Use only a matching title photo
  // at the outer edge, never a caption extracted from inside the document.
  if (layout.documents && articleTopic.length) {
    for (const at of [layout.first, layout.last]) {
      if (!layout.allowed(at)) continue;
      const pos = doc.resolve(at);
      if (
        pos.depth ||
        (at === layout.first
          ? pos.nodeBefore !== null
          : pos.nodeAfter !== null &&
            !(
              pos.nodeAfter.type.name === 'paragraph' &&
              !pos.nodeAfter.textContent.trim()
            ))
      )
        continue;
      const anchor = { text: title, terms: article, after: at };
      const excluded = exclusions(articleTopic, anchor, '');
      const ranked = photos.flatMap((_, i) =>
        titleScores[i] &&
        !excluded[procedures[i]] &&
        (illustrationKey(articleTopic) !== '@panel' || overview[i])
          ? [{ index: i, score: titleScores[i] * 3, paragraph: anchor }]
          : [],
      );
      if (ranked.length)
        groups.push({
          heading: at === layout.first ? 'Начало статьи' : 'Конец статьи',
          topic: articleTopic,
          best: anchor,
          excluded,
          ranked,
        });
    }
  }
  return { groups, photos, layout };
}

// Avoid filling an article with variants of the same generic illustration.
function illustrationKey(topic: string[]) {
  if (
    topic.includes('@exitSign') &&
    topic.every((t) => t === '@exitSign' || t === '@emergency')
  )
    return '@exitSign';
  return topic.length === 1 && ['@panel', '@switchgear'].includes(topic[0])
    ? topic[0]
    : '';
}

// An augmenting path can move a versatile photo to a section with no
// alternative. Assign only the remaining places in the current draft.
function assign(
  groups: Ranked[],
  layout: PhotoLayout,
  reserved = -1,
  subjects?: number[],
) {
  const key = (index: number) => subjects?.[index] ?? index;
  const chosen = new Map<Ranked, Candidate>();
  const owners = new Map<number, Ranked>();
  type Path = { gain: number; steps: [Ranked, Candidate][] };
  while (chosen.size < layout.remaining) {
    const positions = [...chosen.values()].map((item) => item.paragraph.after);
    const covered = new Set(
      [...chosen.keys()].map((g) => illustrationKey(g.topic)).filter(Boolean),
    );
    let paths = new Map<Ranked, Path>();
    for (const group of groups)
      if (
        !chosen.has(group) &&
        !covered.has(illustrationKey(group.topic)) &&
        layout.allowed(group.best.after, positions)
      )
        paths.set(group, { gain: 0, steps: [] });
    let winner: Path | undefined;
    while (paths.size) {
      const next = new Map<Ranked, Path>();
      for (const [group, path] of paths) {
        for (const item of group.ranked.slice(0, layout.limit + 1)) {
          if (key(item.index) === key(reserved)) continue;
          const owner = owners.get(key(item.index));
          if (
            owner === group ||
            (owner && path.steps.some(([g]) => g === owner))
          )
            continue;
          const gain =
            path.gain +
            item.score -
            (owner ? chosen.get(owner)!.score : 0) +
            (path.steps.length
              ? 0
              : layout.bonus(item.paragraph.after, positions));
          const previous = owner ? next.get(owner) : winner;
          if (previous && previous.gain >= gain) continue;
          const step: Path = { gain, steps: [...path.steps, [group, item]] };
          if (owner) next.set(owner, step);
          else winner = step;
        }
      }
      paths = next;
    }
    if (!winner) break;
    for (const [group, item] of winner.steps) {
      chosen.set(group, item);
      owners.set(key(item.index), group);
    }
  }
  return chosen;
}

function excerptFor(p: Paragraph, topic: string[], limit: number) {
  if (p.text.length <= limit || !topic.length) return p.text.slice(0, limit);
  for (let at = 0; at < p.text.length; at += Math.floor(limit / 2)) {
    const excerpt = p.text.slice(at, at + limit).trim();
    if (matches(tokens(excerpt), topic)) return excerpt;
  }
  return p.text.slice(0, limit);
}

export function propose(
  doc: Node,
  catalog: Photo[],
  context: Context = {},
): Suggestion[] {
  return bodyPlan(rankArticle(doc, catalog, context), context);
}

function bodyPlan(
  { groups, photos, layout }: ReturnType<typeof rankArticle>,
  context: Context,
  reserved = -1,
  subjects?: number[],
): Suggestion[] {
  return [...assign(groups, layout, reserved, subjects)]
    .map(([group, item]) => ({
      photo: forArticle(
        photos[item.index],
        [context.title, group.heading, item.paragraph.text].join(' '),
      ),
      score: item.score,
      after: item.paragraph.after,
      section: group.heading,
      excerpt: excerptFor(item.paragraph, group.topic, 120),
    }))
    .sort((a, b) => a.after - b.after);
}

// Reserve a separate cover. Prefer a wide shot relevant to the title,
// leaving scarce subject-specific images available on each side of a document.
export function planArticlePhotos(
  doc: Node,
  catalog: Photo[],
  context: Context = {},
): Suggestion[] {
  const available = articleCatalog(doc, catalog, context.cover);
  const ranked = rankArticle(doc, available, context);
  // Keep the best matching angle per section. Treat the other angles as
  // the same resource when reserving the cover or reassigning body photos.
  const first = new Map<string, number>();
  const subjects = ranked.photos.map((p, index) => {
    const key = photoScene(p.alt);
    if (!key) return index;
    if (!first.has(key)) first.set(key, index);
    return first.get(key)!;
  });
  for (const group of ranked.groups) {
    const seen = new Set<number>();
    group.ranked = group.ranked.filter(({ index }) => {
      if (seen.has(subjects[index])) return false;
      seen.add(subjects[index]);
      return true;
    });
  }
  const body = bodyPlan(ranked, context, -1, subjects);
  const title = context.title?.trim() || '';
  if (
    context.cover ||
    !available.length ||
    (!title && available.length === 1 && body.length)
  )
    return body;
  const titleTerms = tokens(title);
  const topic = focus(titleTerms);
  const banned = exclusions(
    topic,
    { text: title, terms: titleTerms, after: 0 },
    '',
  );
  const bodyScores = new Map<number, number>();
  for (const group of ranked.groups) {
    for (const entry of group.ranked)
      bodyScores.set(
        entry.index,
        Math.max(bodyScores.get(entry.index) ?? 0, entry.score),
      );
  }
  const inBody = new Set(
    body.map((x) => photoScene(x.photo.alt) || x.photo.id),
  );
  const options = ranked.photos
    .flatMap((p, index) => {
      const words = captionTerms(p);
      const direct =
        matches(words, topic) &&
        !banned[photoProcedure(p, words)] &&
        (illustrationKey(topic) !== '@panel' || panelOverview(p));
      if (!direct && !bodyScores.has(index)) return [];
      const shape = p.width / Math.max(1, p.height);
      const score =
        (direct ? 24 : 0) +
        (p.generated ? -1 : 0) +
        2 * overlap(words, titleTerms) +
        Math.min(12, (bodyScores.get(index) ?? 0) / 3) +
        (shape >= 1.35 ? 8 : shape >= 1 ? 3 : 0) +
        Math.min(4, p.width / 400);
      return [{ index, p, score }];
    })
    .sort((a, b) => b.score - a.score || a.index - b.index);
  if (!options.length) return body;
  // Only a photo currently assigned to the text can force reallocation.
  // At most three retries are needed even with thousands of bank photos.
  let best = options[0],
    placements: Suggestion[] = [];
  const tested = new Set<number>();
  for (const candidate of options) {
    if (tested.has(subjects[candidate.index])) continue;
    tested.add(subjects[candidate.index]);
    const others = inBody.has(photoScene(candidate.p.alt) || candidate.p.id)
      ? bodyPlan(ranked, context, candidate.index, subjects)
      : body;
    if (others.length > placements.length) {
      best = candidate;
      placements = others;
    }
    if (others.length === body.length) break;
  }
  const cover: Suggestion = {
    cover: true,
    after: 0,
    photo: forArticle(best.p, title),
    score: best.score,
    section: 'Обложка',
    excerpt: title,
  };
  return [cover, ...placements];
}

export type MissingPhoto = {
  slot: 'cover' | 'body1' | 'body2' | 'body3' | 'before' | 'after';
  heading: string;
  excerpt: string;
  after: number;
};

// Keep the original in place until the replacement and its ALT are approved
// and saved. Only top-level article images can be replaced this way.
export function selectedIllustration(state: EditorState, title: string) {
  const { doc, selection } = state;
  const at = selection.from;
  const image = doc.nodeAt(at);
  if (
    selection.$from.depth ||
    image?.type.name !== 'image' ||
    selection.to !== at + image.nodeSize
  )
    return;
  const layout = photoLayout(doc);
  const index = layout.images.indexOf(at);
  if (index < 0 || index >= layout.limit) return;
  const side = layout.zone(at);
  if (side === 'between') return;
  const slot =
    side === 'body' ? (['body1', 'body2', 'body3'] as const)[index] : side;
  let heading = '',
    excerpt = '';
  doc.forEach((node, pos) => {
    if (
      pos >= at ||
      (layout.documents && pos >= layout.first && pos < layout.last)
    )
      return;
    if (side === 'after' && pos < layout.last) return;
    if (node.type.name === 'heading') {
      heading = node.textContent.trim();
      excerpt = '';
    }
    if (node.type.name === 'paragraph' && node.textContent.trim())
      excerpt = node.textContent.trim();
  });
  const gap: MissingPhoto = {
    slot,
    heading: (
      heading ||
      (side === 'before'
        ? 'До документов'
        : side === 'after'
          ? 'После документов'
          : 'Вступление')
    ).slice(0, 120),
    excerpt: (excerpt || heading || title.trim().slice(0, 160)).slice(0, 220),
    after: at,
  };
  return {
    doc,
    title,
    gap,
    alt: String(image.attrs.alt || ''),
    local: localId(String(image.attrs.src)),
  };
}

export function replaceIllustration(
  state: EditorState,
  original: NonNullable<ReturnType<typeof selectedIllustration>>,
  photo: Photo,
) {
  const at = original.gap.after;
  if (
    state.doc !== original.doc ||
    state.doc.nodeAt(at)?.type.name !== 'image' ||
    !photo.alt.trim() ||
    usedPhotos(state.doc).has(photo.id.slice(0, 32))
  )
    throw Error('Фото или текст изменились. Выберите изображение заново.');
  return closeHistory(state.tr).setNodeMarkup(at, undefined, {
    src: srcFor(photo),
    alt: photo.alt.trim(),
    width: photo.width,
    height: photo.height,
  });
}

// Keep the plan and all existing images in place. Only use ordinary text
// outside the span of document cards, with the same rules as local matching.
export function missingPhotos(
  doc: Node,
  title: string,
  cover: string,
  selected: Suggestion[],
): MissingPhoto[] {
  const subject = title.trim().slice(0, 160);
  if (!subject) return [];
  const { groups, layout } = rankArticle(doc, [], { title: subject, cover });
  const positions = selected.filter((s) => !s.cover).map((s) => s.after);
  const result: MissingPhoto[] = [];
  if (!cover && !selected.some((s) => s.cover)) {
    const topic = focus(tokens(subject));
    const lead = groups.find((g) => matches(g.best.terms, topic))?.best;
    result.push({
      slot: 'cover',
      heading: 'Обложка',
      excerpt: lead ? excerptFor(lead, topic, 220) : subject,
      after: 0,
    });
  }
  if (positions.length >= layout.remaining) return result;
  const occupied = new Set(positions);
  for (const section of sectionsOf(doc, layout)) {
    if (section.paragraphs.some((p) => occupied.has(p.after)))
      for (const p of section.paragraphs) occupied.add(p.after);
  }
  const targets = groups.filter((g) => !occupied.has(g.best.after));
  // An evenly spaced introduction can rank above the only unillustrated
  // subject. Prefer evidence in the actual paragraph over an inherited title.
  const relevance = new Map(
    targets.map((g) => [
      g.best.after,
      matches(g.best.terms, g.topic)
        ? matches(tokens(g.heading), g.topic)
          ? 2
          : 1
        : 0,
    ]),
  );
  // An article consisting of document cards alone has no text to send.
  // Use its title at the two outer boundaries, even for an unfamiliar topic.
  const choices = targets.map((g) => ({
    heading: g.heading.slice(0, 120),
    excerpt: excerptFor(g.best, g.topic, 220),
    after: g.best.after,
  }));
  if (layout.documents) {
    if (layout.first === 0)
      choices.push({ heading: 'До документов', excerpt: subject, after: 0 });
    if (
      layout.last === doc.content.size ||
      (doc.lastChild?.type.name === 'paragraph' &&
        !doc.lastChild.textContent.trim() &&
        layout.last === doc.content.size - doc.lastChild.nodeSize)
    )
      choices.push({
        heading: 'После документов',
        excerpt: subject,
        after: layout.last,
      });
  }
  const remaining: typeof choices = [];
  while (positions.length < layout.remaining) {
    const best = choices
      .filter((c) => layout.allowed(c.after, positions))
      .sort(
        (a, b) =>
          (relevance.get(b.after) ?? 0) - (relevance.get(a.after) ?? 0) ||
          layout.bonus(b.after, positions) - layout.bonus(a.after, positions),
      )[0];
    if (!best) break;
    positions.push(best.after);
    remaining.push(best);
  }
  const order = [...layout.images, ...positions].sort((a, b) => a - b);
  const slots = ['body1', 'body2', 'body3'] as const;
  for (const item of remaining.sort((a, b) => a.after - b.after)) {
    const slot = layout.documents
      ? layout.zone(item.after) === 'before'
        ? 'before'
        : 'after'
      : slots[order.indexOf(item.after)];
    result.push({ ...item, slot });
  }
  return result;
}

function fitSuggestions(layout: PhotoLayout, proposals: Suggestion[]) {
  const chosen: Suggestion[] = [];
  const positions: number[] = [];
  while (chosen.length < layout.remaining) {
    const next = proposals
      .filter((s) => layout.allowed(s.after, positions))
      .sort(
        (a, b) =>
          layout.bonus(b.after, positions) - layout.bonus(a.after, positions),
      )[0];
    if (!next) break;
    chosen.push(next);
    positions.push(next.after);
  }
  return chosen.sort((a, b) => a.after - b.after);
}

// A partial AI answer should not remove a valid local placement.
export function completePlan(
  layout: PhotoLayout,
  original: Suggestion[],
  suggestions: Suggestion[],
) {
  const cover = original.find((p) => p.cover);
  const result: Suggestion[] = [];
  const ids = new Set(cover ? [cover.photo.id] : []);
  for (const item of [...suggestions, ...original]) {
    if (
      item.cover ||
      ids.has(item.photo.id) ||
      (cover && sameScene(cover.photo, item.photo)) ||
      result.some((s) => sameScene(s.photo, item.photo)) ||
      !layout.allowed(
        item.after,
        result.map((s) => s.after),
      )
    )
      continue;
    ids.add(item.photo.id);
    result.push(item);
  }
  if (result.length + Number(!!cover) < original.length) return original;
  result.sort((a, b) => a.after - b.after);
  return cover ? [cover, ...result] : result;
}

export function insertPhotos(state: EditorState, choices: Suggestion[]) {
  const layout = photoLayout(state.doc);
  const added: number[] = [];
  const tr = closeHistory(state.tr);
  const seen = usedPhotos(state.doc);
  for (const { photo, after, cover } of [...choices].sort(
    (a, b) => b.after - a.after,
  )) {
    const pos = state.doc.resolve(after);
    if (
      cover ||
      !layout.allowed(after, added) ||
      pos.depth ||
      (pos.nodeBefore?.type.name !== 'paragraph' &&
        !(
          after === layout.last &&
          pos.nodeBefore?.type.name === 'documentCallout'
        ) &&
        !(
          after === 0 &&
          layout.first === 0 &&
          pos.nodeAfter?.type.name === 'documentCallout'
        )) ||
      seen.has(photo.id.slice(0, 32)) ||
      !photo.alt.trim()
    )
      throw new Error('Проверьте абзац и описание фотографии.');
    seen.add(photo.id.slice(0, 32));
    added.push(after);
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

export function semanticInput(
  doc: Node,
  catalog: Photo[],
  context: Context = {},
) {
  const { groups, photos, layout } = rankArticle(doc, catalog, context);
  // Long lists of instructions must not crowd the material after them out
  // of the request. Pass only ordinary paragraphs to the optional AI.
  const batch =
    groups.length <= 24
      ? groups
      : Array.from(
          { length: 24 },
          (_, i) => groups[Math.round((i * (groups.length - 1)) / 23)],
        );
  const targets = batch.map((g) => ({
    heading: g.heading.slice(0, 120),
    excerpt: excerptFor(g.best, g.topic, 220),
    after: g.best.after,
    topic: g.topic,
    excluded: g.excluded,
  }));
  // Round-robin across sections. Sixty photos from a single popular theme
  // must not crowd a rare, relevant photo out of the model's input.
  const pool = new Set<number>();
  for (let n = 0; n < 60 && pool.size < 60; n++) {
    let more = false;
    for (const group of batch) {
      const item = group.ranked[n];
      if (!item) continue;
      more = true;
      pool.add(item.index);
      if (pool.size === 60) break;
    }
    if (!more) break;
  }
  // Give the optional semantic lookup a chance to interpret terminology
  // outside the dictionary, including short names used by the author.
  if (pool.size < 60 && batch.some((g) => !g.ranked.length)) {
    const words = new Set(
      batch
        .filter((g) => !g.ranked.length)
        .flatMap((g) => [...tokens(g.heading), ...g.best.terms]),
    );
    const open = batch.some((g) => !g.topic.length);
    const alternatives = photos
      .map((photo, index) => {
        const terms = captionTerms(photo);
        return {
          index,
          score: overlap(terms, words),
          unknown: !focus(terms).length,
        };
      })
      .filter((x) => !pool.has(x.index) && (open || x.unknown));
    for (const item of alternatives.sort((a, b) => b.score - a.score)) {
      pool.add(item.index);
      if (pool.size === 60) break;
    }
  }
  return { targets, photos: [...pool].map((i) => photos[i]), layout };
}

export function semanticPlan(
  input: ReturnType<typeof semanticInput>,
  pairs: { section: number; photo: number }[],
  title = '',
): Suggestion[] {
  const result: Suggestion[] = [];
  const used = new Set<string>();
  const illustrated = new Set<string>();
  for (const pair of pairs) {
    const target = input.targets[pair.section],
      photo = input.photos[pair.photo];
    if (
      !target ||
      !photo ||
      used.has(photo.id) ||
      result.some((s) => sameScene(s.photo, photo)) ||
      result.some((s) => s.after === target.after)
    )
      continue;
    const terms = captionTerms(photo);
    const key = illustrationKey(target.topic);
    if (key && illustrated.has(key)) continue;
    if (key === '@panel' && !panelOverview(photo)) continue;
    if (target.excluded[photoProcedure(photo, terms)]) continue;
    if (
      target.topic.length &&
      focus(terms).length &&
      !matches(terms, target.topic)
    )
      continue;
    if (key) illustrated.add(key);
    used.add(photo.id);
    result.push({
      section: target.heading,
      excerpt: target.excerpt,
      after: target.after,
      photo: forArticle(
        photo,
        [title, target.heading, target.excerpt].join(' '),
      ),
      score: 0,
    });
  }
  return fitSuggestions(input.layout, result);
}
