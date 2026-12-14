import { Editor, Extension } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { TextStyleKit } from '@tiptap/extension-text-style';
import TextAlign from '@tiptap/extension-text-align';
import Image from '@tiptap/extension-image';
import { TableKit } from '@tiptap/extension-table';
import Placeholder from '@tiptap/extension-placeholder';
import { Node } from '@tiptap/core';

const Gallery = Node.create({
    name: 'cmsGallery',
    group: 'block',
    atom: true,
    selectable: true,
    addAttributes() {
        return {
            galleryId: { default: null, parseHTML: element => element.getAttribute('data-gallery-id'), renderHTML: attrs => attrs.galleryId ? { 'data-gallery-id': attrs.galleryId } : {} },
            displayMode: { default: 'grid', parseHTML: element => element.getAttribute('data-gallery-display') === 'slider' ? 'slider' : 'grid', renderHTML: attrs => ({ 'data-gallery-display': attrs.displayMode === 'slider' ? 'slider' : 'grid' }) },
        };
    },
    parseHTML() { return [{ tag: 'figure[data-gallery-id]' }]; },
    renderHTML({ HTMLAttributes }) { return ['figure', { ...HTMLAttributes, class: 'cms-gallery-placeholder', contenteditable: 'false' }, 'گالری تصاویر']; },
    addCommands() {
        return { insertCmsGallery: attributes => ({ commands }) => commands.insertContent({ type: this.name, attrs: attributes }) };
    },
});

const MediaImage = Image.extend({
    addAttributes() {
        return { ...this.parent?.(), mediaId: { default: null, parseHTML: element => element.getAttribute('data-media-id'), renderHTML: attrs => attrs.mediaId ? { 'data-media-id': attrs.mediaId } : {} } };
    },
});

const Direction = Extension.create({
    name: 'contentDirection',
    addGlobalAttributes() {
        return [{
            types: ['paragraph', 'heading', 'blockquote', 'bulletList', 'orderedList', 'listItem', 'codeBlock', 'tableCell', 'tableHeader'],
            attributes: {
                dir: {
                    default: 'rtl',
                    parseHTML: element => ['rtl', 'ltr', 'auto'].includes(element.getAttribute('dir')) ? element.getAttribute('dir') : 'rtl',
                    renderHTML: attributes => ({ dir: ['rtl', 'ltr', 'auto'].includes(attributes.dir) ? attributes.dir : 'rtl' }),
                },
            },
        }];
    },
});

window.ModularCMSTiptap = {
    create({ element, content = '', onUpdate = () => {} }) {
        return new Editor({
            element,
            content: content || '<p></p>',
            extensions: [
                StarterKit.configure({ link: { openOnClick: false, enableClickSelection: false } }),
                TextStyleKit.configure({ backgroundColor: false, fontFamily: false, fontSize: false, lineHeight: false }),
                TextAlign.configure({ types: ['heading', 'paragraph'] }),
                MediaImage.configure({ inline: false, allowBase64: false }),
                Gallery,
                TableKit.configure({ table: { resizable: true } }),
                Placeholder.configure({ placeholder: 'نوشتن محتوای فارسی را آغاز کنید…' }),
                Direction,
            ],
            editorProps: {
                attributes: { dir: 'rtl', lang: 'fa', class: 'tiptap-prose' },
            },
            onUpdate: ({ editor }) => onUpdate(editor),
        });
    },
};
