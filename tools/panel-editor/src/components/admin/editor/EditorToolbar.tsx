import type { Editor } from '@tiptap/react';
import { imageModels, type ImageModel, type PhotoProgress } from './generatePhotos';
export default function EditorToolbar({
  editor,
  linksOpen,
  linksCount,
  onLink,
  onLinks,
  onImage,
  onBank,
  bankOpen,
  onAutoPhotos,
  photoProgress,
  imageModel,
  onImageModel,
  onDocument,
  disabled,
}: {
  editor: Editor;
  linksOpen: boolean;
  linksCount: number;
  onLink: () => void;
  onLinks: () => void;
  onImage: (file: File) => void;
  onBank: () => void;
  bankOpen: boolean;
  onAutoPhotos?: () => void;
  photoProgress?: PhotoProgress;
  imageModel: ImageModel;
  onImageModel: (model: ImageModel) => void;
  onDocument: () => void;
  disabled: boolean;
}) {
  const tools = [
    {
      label: 'B',
      title: 'Полужирный',
      active: editor.isActive('bold'),
      run: () => editor.chain().focus().toggleBold().run(),
    },
    {
      label: 'I',
      title: 'Курсив',
      active: editor.isActive('italic'),
      run: () => editor.chain().focus().toggleItalic().run(),
    },
    {
      label: 'H2',
      title: 'Заголовок второго уровня',
      active: editor.isActive('heading', { level: 2 }),
      run: () => editor.chain().focus().toggleHeading({ level: 2 }).run(),
    },
    {
      label: 'H3',
      title: 'Заголовок третьего уровня',
      active: editor.isActive('heading', { level: 3 }),
      run: () => editor.chain().focus().toggleHeading({ level: 3 }).run(),
    },
    {
      label: '• Список',
      title: 'Маркированный список',
      active: editor.isActive('bulletList'),
      run: () => editor.chain().focus().toggleBulletList().run(),
    },
    {
      label: '1. Список',
      title: 'Нумерованный список',
      active: editor.isActive('orderedList'),
      run: () => editor.chain().focus().toggleOrderedList().run(),
    },
    {
      label: 'Ссылка',
      title: 'Добавить или изменить ссылку',
      active: editor.isActive('link'),
      run: onLink,
    },
    {
      label: `Ссылки (${linksCount})`,
      title: 'Ссылки в статье',
      active: linksOpen,
      run: onLinks,
    },
    {
      label: 'Tx',
      title: 'Очистить форматирование',
      active: false,
      run: () => editor.chain().focus().clearNodes().unsetAllMarks().run(),
    },
    {
      label: 'Врезка',
      title: 'Выделенный блок',
      active: editor.isActive('blockquote'),
      run: () => editor.chain().focus().toggleBlockquote().run(),
    },
    {
      label: 'Документ',
      title: 'Врезка документа',
      active: editor.isActive('documentCallout'),
      run: onDocument,
    },
    {
      label: 'Таблица',
      title: 'Вставить таблицу 3 × 3',
      active: editor.isActive('table'),
      run: () =>
        editor
          .chain()
          .focus()
          .insertTable({ rows: 3, cols: 3, withHeaderRow: true })
          .run(),
    },
  ];
  const tableTools = [
    [
      '+ строка',
      'Добавить строку снизу',
      () => editor.chain().focus().addRowAfter().run(),
    ],
    [
      '− строка',
      'Удалить текущую строку',
      () => editor.chain().focus().deleteRow().run(),
    ],
    [
      '+ столбец',
      'Добавить столбец справа',
      () => editor.chain().focus().addColumnAfter().run(),
    ],
    [
      '− столбец',
      'Удалить текущий столбец',
      () => editor.chain().focus().deleteColumn().run(),
    ],
    [
      'Удалить таблицу',
      'Удалить всю таблицу',
      () => editor.chain().focus().deleteTable().run(),
    ],
  ] as const;
  return (
    <div
      className="editor-toolbar"
      role="toolbar"
      aria-label="Форматирование текста"
    >
      {tools.map((tool) => (
        <button
          key={tool.title}
          type="button"
          title={tool.title}
          aria-label={tool.title}
          aria-pressed={tool.active}
          disabled={disabled}
          onClick={tool.run}
        >
          {tool.label}
        </button>
      ))}
      {editor.isActive('table') &&
        tableTools.map(([label, title, run]) => (
          <button
            key={title}
            type="button"
            title={title}
            disabled={disabled}
            onClick={run}
          >
            {label}
          </button>
        ))}
      <label className="editor-upload-control">
        Изображение
        <input
          type="file"
          aria-label="Изображение в тексте"
          accept="image/jpeg,image/png,image/webp"
          disabled={disabled}
          onChange={(event) => {
            const file = event.target.files?.[0];
            if (file) onImage(file);
            event.target.value = '';
          }}
        />
      </label>
      <button type="button" disabled={disabled} aria-expanded={bankOpen}
        onMouseDown={(event) => event.preventDefault()} onClick={onBank}>
        Взять из фотобанка
      </button>
      <label className="bank-model">
        Модель
        <select
          aria-label="Модель генерации изображений"
          value={imageModel}
          disabled={disabled || !!photoProgress}
          onChange={(event) => {
            const value = event.target.value;
            if (Object.hasOwn(imageModels, value)) onImageModel(value as ImageModel);
          }}
        >
          {Object.entries(imageModels).map(([id, name]) => (
            <option key={id} value={id}>{name}</option>
          ))}
        </select>
      </label>
      <button type="button" disabled={disabled || !onAutoPhotos}
        title={photoProgress?.label || 'Подобрать и вставить фото. Для недостающих отправить название, заголовки и отрывки статьи в ai.d1n0tf.ru. До 4 платных иллюстраций · ' + imageModels[imageModel] + '.'}
        className={photoProgress ? 'bank-counter' : undefined}
        onMouseDown={(event) => event.preventDefault()} onClick={onAutoPhotos}>
        {photoProgress ? 'Фото · ' + photoProgress.ready + ' из ' + photoProgress.total : 'Автофото · платно'}
      </button>
      <button
        type="button"
        title="Отменить"
        aria-label="Отменить"
        disabled={disabled || !editor.can().undo()}
        onClick={() => editor.chain().focus().undo().run()}
      >
        ↶
      </button>
      <button
        type="button"
        title="Повторить"
        aria-label="Повторить"
        disabled={disabled || !editor.can().redo()}
        onClick={() => editor.chain().focus().redo().run()}
      >
        ↷
      </button>
    </div>
  );
}
