import PhotoPicker from './PhotoPicker';
import { defaultImageModel, type ImageModel, type PhotoProgress } from './generatePhotos';
import '@/styles/photo-bank.css';
import { useEffect, useReducer, useRef, useState } from 'react';
import { isHistoryTransaction } from '@tiptap/pm/history';
import type { Node as EditorNode } from '@tiptap/pm/model';
import { EditorContent, useEditor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import { TableKit } from '@tiptap/extension-table';
import { safeArticleLink } from '@/features/articles/links';
import EditorToolbar from './EditorToolbar';
import EditorLinks, { editorLinks, type EditorLink } from './EditorLinks';
import EditorLinkDialog from './EditorLinkDialog';
import EditorDocumentDialog from './EditorDocumentDialog';
import { DocumentCallout, documentTarget, applyDocument, unwrapDocument, type DocumentTarget } from './DocumentCallout';
import { imageSelectionError, uploadImage } from '../articles/api';

const ArticleImage = Image.extend({
  addAttributes() {
    return {
      ...this.parent?.(),
      width: { default: null },
      height: { default: null },
    };
  },
});
export default function RichTextEditor({
  articleTitle,
  cover,
  coverAlt,
  setCover,
  value,
  onChange,
  disabled = false,
}: {
  articleTitle: string;
  cover: string;
  coverAlt: string;
  setCover: (src: string, alt: string) => void;
  value: string;
  onChange: (content: string) => void;
  disabled?: boolean;
}) {
  const [, refresh] = useReducer((value) => value + 1, 0);
  const [bankOpen, setBankOpen] = useState(false);
  const [autoPhotos, setAutoPhotos] = useState(false);
  const [imageModel, setImageModel] = useState<ImageModel>(defaultImageModel);
  const [photoProgress, setPhotoProgress] = useState<PhotoProgress>();
  const [photoNote, setPhotoNote] = useState('');
  function togglePhotos(auto = false) {
    setPhotoNote('');
    setAutoPhotos(auto);
    setBankOpen((open) => !open);
  }
  const [linksOpen, setLinksOpen] = useState(false);
  const [link, setLink] = useState<{
    href: string;
    from: number;
    to: number;
  }>();
  const [error, setError] = useState('');
  const [uploading, setUploading] = useState(false);
  const [documentDialog, setDocumentDialog] = useState<{ from: number; to: number; target?: DocumentTarget }>();
  // The cover lives in the article form, outside the ProseMirror document.
  // Couple it to this insertion only. Never undo a subsequent manual edit.
  const coverChange = useRef<{
    before: EditorNode; after: EditorNode; src: string; alt: string; previousAlt: string;
  } | null>(null);
  const editor = useEditor({
    immediatelyRender: false,
    extensions: [
      StarterKit.configure({
        heading: { levels: [2, 3] },
        link: {
          openOnClick: false,
          autolink: false,
          isAllowedUri: (url) => safeArticleLink(url),
        },
      }),
      ArticleImage.configure({ allowBase64: false }),
      DocumentCallout,
      TableKit.configure({ table: { resizable: false, renderWrapper: true } }),
    ],
    content: value || '',
    editorProps: {
      attributes: {
        role: 'textbox',
        'aria-label': 'Текст статьи',
        'aria-multiline': 'true',
      },
    },
    onTransaction: ({ transaction: tr, editor: current }) => {
      // The trailing-node plugin may append a paragraph after a final image.
      const after = current.state.doc;
      const main = tr.getMeta('nwdPhotoCover');
      const change = coverChange.current;
      if (main) {
        coverChange.current = { ...main, before: tr.before, after, previousAlt: coverAlt };
        setCover(main.src, main.alt);
      } else if (change && isHistoryTransaction(tr)) {
        if (tr.before.eq(change.after) && after.eq(change.before)) {
          if (cover === change.src && coverAlt === change.alt) setCover('', change.previousAlt);
          else coverChange.current = null;
        } else if (tr.before.eq(change.before) && after.eq(change.after)) {
          if (!cover && coverAlt === change.previousAlt) setCover(change.src, change.alt);
          else coverChange.current = null;
        }
      }
      refresh();
    },
    onUpdate: ({ editor }) => onChange(editor.getHTML()),
  });
  useEffect(() => {
    if (editor && value !== editor.getHTML())
      editor.commands.setContent(value || '<p></p>', { emitUpdate: false });
  }, [value, editor]);
  useEffect(() => {
    editor?.setEditable(!disabled);
  }, [disabled, editor]);
  if (!editor) return <p role="status">Загрузка редактора…</p>;
  const links = editorLinks(editor);
  const select = (item: EditorLink) =>
    editor
      .chain()
      .focus()
      .setTextSelection({ from: item.from, to: item.to })
      .run();
  async function addImage(file: File) {
    const problem = imageSelectionError(file);
    setError(problem);
    if (problem) return;
    setUploading(true);
    try {
      const image = await uploadImage(file);
      const alt = window.prompt('Введите описание изображения') || '';
      editor!
        .chain()
        .focus()
        .setImage({
          src: image.url,
          alt,
          ...{ width: image.width, height: image.height },
        })
        .run();
    } catch (error) {
      setError(
        error instanceof Error
          ? error.message
          : 'Не удалось загрузить изображение.',
      );
    } finally {
      setUploading(false);
    }
  }
  function editLink() {
    if (editor!.state.selection.empty && !editor!.isActive('link')) {
      setError('Сначала выделите текст для ссылки.');
      return;
    }
    if (editor!.isActive('link')) editor!.chain().extendMarkRange('link').run();
    const { from, to } = editor!.state.selection;
    setLink({
      href: String(editor!.getAttributes('link').href || ''),
      from,
      to,
    });
    setError('');
  }
  return (
    <div className="article-editor-shell">
      <EditorToolbar
        editor={editor}
        linksOpen={linksOpen}
        linksCount={links.length}
        onLink={editLink}
        onLinks={() => setLinksOpen(!linksOpen)}
        onImage={addImage}
        bankOpen={bankOpen}
        onBank={() => togglePhotos()}
        photoProgress={photoProgress}
        imageModel={imageModel}
        onImageModel={setImageModel}
        onAutoPhotos={!bankOpen && !photoProgress && articleTitle.trim() ? () => togglePhotos(true) : undefined}
        onDocument={() => setDocumentDialog({ from: editor.state.selection.from, to: editor.state.selection.to, target: documentTarget(editor) })}
        disabled={disabled || uploading}
      />
      {linksOpen && (
        <EditorLinks
          links={links}
          onSelect={select}
          onEdit={(item) => setLink(item)}
          onRemove={(item) =>
            editor
              .chain()
              .focus()
              .setTextSelection({ from: item.from, to: item.to })
              .unsetLink()
              .run()
          }
        />
      )}
      {(bankOpen || photoProgress) && !disabled && (
        <PhotoPicker editor={editor} title={articleTitle} cover={cover} setCover={setCover}
          imageModel={imageModel}
          open={bankOpen} autoStart={autoPhotos} onConsumed={() => setAutoPhotos(false)}
          progress={photoProgress} setProgress={setPhotoProgress} onBackground={setPhotoNote} />
      )}
      {!bankOpen && !photoProgress && photoNote && (
        <div role="status" className="bank-notice">
          <span>{photoNote}</span>
          <button type="button" className="bank-secondary" onClick={() => togglePhotos()}>Открыть подборку</button>
        </div>
      )}
      <EditorContent editor={editor} className="article-editor-content" />
      {documentDialog && <EditorDocumentDialog title={documentDialog.target?.title || 'Образец документа'} editing={documentDialog.target?.kind === 'documentCallout'} onClose={() => setDocumentDialog(undefined)} onSave={title => { const ok = applyDocument(editor, title, documentDialog, documentDialog.target); if (ok) setDocumentDialog(undefined); return ok; }} onRemove={documentDialog.target?.kind === 'documentCallout' ? () => { if (unwrapDocument(editor, documentDialog.target!)) setDocumentDialog(undefined); } : undefined} />}
      {uploading && <p role="status">Загрузка изображения…</p>}
      {error && (
        <p className="form-error" role="alert">
          {error}
        </p>
      )}
      {link && (
        <EditorLinkDialog
          value={link.href}
          onClose={() => setLink(undefined)}
          onSave={(href) => {
            const chain = editor
              .chain()
              .focus()
              .setTextSelection({ from: link.from, to: link.to });
            if (href) chain.setLink({ href }).run();
            else chain.unsetLink().run();
            setLink(undefined);
          }}
        />
      )}
    </div>
  );
}
