import type { Node } from '@tiptap/pm/model';

// Work in editor positions. A set of document cards is one protected span,
// even if the cards have their own headings, pictures and separator text.
export function photoLayout(doc: Node) {
  let first = Infinity,
    last = -1;
  const images: number[] = [];
  doc.descendants((node, at) => {
    if (node.type.name === 'documentCallout') {
      first = Math.min(first, at);
      last = at + node.nodeSize;
      return false;
    }
    if (node.type.name === 'image') images.push(at);
  });
  const documents = last >= 0;
  const limit = documents ? 2 : 3;
  const remaining = Math.max(0, limit - images.length);
  const zone = (at: number) =>
    !documents
      ? 'body'
      : at <= first
        ? 'before'
        : at >= last
          ? 'after'
          : 'between';
  const taken = (at: number) =>
    at < first ? 'before' : at >= last ? 'after' : 'between';
  const misplaced =
    images.length > limit ||
    (documents &&
      (images.some((p) => taken(p) === 'between') ||
        new Set(images.map(taken)).size !== images.length));
  const allowed = (at: number, planned: number[] = []) => {
    if (
      planned.length >= remaining ||
      planned.includes(at) ||
      images.includes(at)
    )
      return false;
    if (!documents) return true;
    const side = zone(at);
    return (
      side !== 'between' &&
      !images.some((p) => taken(p) === side) &&
      !planned.some((p) => zone(p) === side)
    );
  };
  const bonus = (at: number, planned: number[]) => {
    const size = doc.content.size || 1;
    if (documents) {
      // Prefer a relevant paragraph approaching the examples and an early
      // paragraph in the commentary that follows them.
      const distance =
        at <= first
          ? Math.abs(at / (first || 1) - 0.72)
          : Math.abs((at - last) / (size - last || 1) - 0.28);
      return 24 * (1 - distance);
    }
    const ratio = at / size;
    const nearest = Math.min(
      ...[0.2, 0.5, 0.8].map((x) => Math.abs(x - ratio)),
    );
    const gap = Math.min(
      0.25,
      ...images.concat(planned).map((p) => Math.abs(at - p) / size),
    );
    return 80 * gap - 36 * nearest;
  };
  return {
    documents,
    first,
    last,
    limit,
    remaining,
    images,
    misplaced,
    allowed,
    zone,
    bonus,
  };
}
export type PhotoLayout = ReturnType<typeof photoLayout>;
