import { Editor, Extension } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { TextStyleKit } from '@tiptap/extension-text-style';
import TextAlign from '@tiptap/extension-text-align';
import Image from '@tiptap/extension-image';
import { TableKit } from '@tiptap/extension-table';
import Placeholder from '@tiptap/extension-placeholder';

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
                Image.configure({ inline: false, allowBase64: false }),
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
