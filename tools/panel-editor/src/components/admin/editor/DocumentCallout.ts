import { Node, type Editor } from '@tiptap/core';
import { NodeSelection, Plugin } from '@tiptap/pm/state';
import { Fragment, Slice, type Node as ProseNode } from '@tiptap/pm/model';

const newDocumentId = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), n => n.toString(16).padStart(2, '0')).join('');

export const DocumentCallout = Node.create({
  name: 'documentCallout', group: 'block', content: 'block+', defining: true,
  addAttributes() {
    return { documentId: { default: null, parseHTML: e => e.getAttribute('data-nwd-id'), renderHTML: a => /^[a-f0-9]{32}$/.test(a.documentId || '') ? { 'data-nwd-id': a.documentId } : {} }, title: { default: 'Образец документа', parseHTML: element => element.getAttribute('data-title') || 'Образец документа', renderHTML: attrs => ({ 'data-title': attrs.title }) } };
  },
  addProseMirrorPlugins() {
    return [new Plugin({
      props: {
        transformPasted: (slice, view) => {
          const existing = new Set<string>();
          view.state.doc.descendants(node => {
            if (node.type.name === 'documentCallout' && node.attrs.documentId) existing.add(node.attrs.documentId);
          });
          const map = (fragment: Fragment): Fragment => {
            const nodes: ProseNode[] = [];
            fragment.forEach(node => {
              let next = node.isLeaf ? node : node.copy(map(node.content));
              if (next.type.name === 'documentCallout') {
                const original = next.attrs.documentId;
                const id = !original || existing.has(original) ? newDocumentId() : original;
                existing.add(id);
                next = next.type.create({ ...next.attrs, documentId: id }, next.content, next.marks);
              }
              nodes.push(next);
            });
            return Fragment.fromArray(nodes);
          };
          return new Slice(map(slice.content), slice.openStart, slice.openEnd);
        },
      },
    })];
  },
  parseHTML() {
    return [{ tag: 'section[data-nwd-document="1"]', contentElement: element => (element.querySelector(':scope > details > [data-nwd-document-body]') || element) as HTMLElement }];
  },
  renderHTML({ HTMLAttributes }) { return ['section', { ...HTMLAttributes, 'data-nwd-document': '1' }, 0]; },
});
export type DocumentTarget = { from: number; to: number; kind: 'documentCallout' | 'blockquote'; title: string };
export function documentTarget(editor: Editor): DocumentTarget | undefined {
  const { $from } = editor.state.selection;
  if (editor.state.selection instanceof NodeSelection && editor.state.selection.node.type.name === 'documentCallout') {
    return { from: editor.state.selection.from, to: editor.state.selection.to, kind: 'documentCallout', title: editor.state.selection.node.attrs.title };
  }
  for (const kind of ['documentCallout', 'blockquote'] as const) {
    for (let depth = $from.depth; depth > 0; depth--) {
      const node = $from.node(depth);
      if (node.type.name === kind) return { from: $from.before(depth), to: $from.after(depth), kind, title: kind === 'documentCallout' ? node.attrs.title : 'Образец документа' };
    }
  }
}
export function applyDocument(editor: Editor, title: string, selection: { from: number; to: number }, target?: DocumentTarget) {
  const attrs = { documentId: newDocumentId(), title: title.trim().slice(0, 160) || 'Образец документа' };
  if (target) {
    const node = editor.state.doc.nodeAt(target.from);
    if (!node || node.type.name !== target.kind) return false;
    if (node.attrs.documentId) attrs.documentId = node.attrs.documentId;
    return editor.chain().focus().insertContentAt({ from: target.from, to: target.to }, { type: 'documentCallout', attrs, content: node.toJSON().content }).run();
  }
  if (selection.from !== selection.to) return editor.chain().focus().setTextSelection(selection).wrapIn('documentCallout', attrs).run();
  return editor.chain().focus().setTextSelection(selection.from).insertContent({ type: 'documentCallout', attrs, content: [{ type: 'paragraph' }] }).run();
}
export function unwrapDocument(editor: Editor, target: DocumentTarget) {
  const node = editor.state.doc.nodeAt(target.from);
  if (!node || node.type.name !== 'documentCallout') return false;
  return editor.chain().focus().insertContentAt({ from: target.from, to: target.to }, node.toJSON().content || [{ type: 'paragraph' }]).run();
}
