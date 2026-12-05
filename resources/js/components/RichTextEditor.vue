<template>
    <div class="rich-editor-wrap rounded-xl overflow-hidden border border-slate-200 bg-white">
        <Editor
            v-model="content"
            license-key="gpl"
            :init="editorInit"
            :disabled="disabled"
            @init="onEditorInit"
        />
    </div>
</template>

<script setup>
import { computed, shallowRef } from 'vue';
import Editor from '@tinymce/tinymce-vue';
import tinymce from 'tinymce/tinymce';

// Core self-hosted modules (bundled offline via Vite, no external CDN / API key)
import 'tinymce/icons/default';
import 'tinymce/themes/silver';
import 'tinymce/models/dom';

// Rich formatting plugins mirroring MS Word
import 'tinymce/plugins/lists';
import 'tinymce/plugins/advlist';
import 'tinymce/plugins/table';
import 'tinymce/plugins/searchreplace';
import 'tinymce/plugins/nonbreaking';
import 'tinymce/plugins/fullscreen';
import 'tinymce/plugins/visualblocks';
import 'tinymce/plugins/charmap';

// UI Skin & content styles inlined cleanly for Dompdf-consistent visual output
import 'tinymce/skins/ui/oxide/skin.min.css';
import oxideContentCss from 'tinymce/skins/ui/oxide/content.min.css?inline';
import defaultContentCss from 'tinymce/skins/content/default/content.min.css?inline';

if (typeof window !== 'undefined' && !window.tinymce) {
    window.tinymce = tinymce;
}

const props = defineProps({
    modelValue: { type: String, default: '' },
    height: { type: Number, default: 320 },
    placeholder: { type: String, default: 'Ketik naskah surat di sini...' },
    disabled: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue']);
const editorInstance = shallowRef(null);

const content = computed({
    get: () => props.modelValue || '',
    set: (val) => emit('update:modelValue', val),
});

const documentStyle = `
${oxideContentCss}
${defaultContentCss}
body {
    font-family: "Times New Roman", "DejaVu Serif", Times, serif;
    font-size: 11.5pt;
    line-height: 1.5;
    color: #0f172a;
    margin: 14px 18px;
}
p { margin: 0 0 8px 0; }
table { border-collapse: collapse; width: 100%; }
td, th { vertical-align: top; padding: 2px 4px; }
table[border="0"] td, table[border="0"] th,
table:not([border]) td, table:not([border]) th {
    border: 1px dashed #cbd5e1;
}
ul, ol { margin: 4px 0 8px 0; padding-left: 22px; }
`;

const editorInit = computed(() => ({
    license_key: 'gpl',
    skin: false,
    content_css: false,
    height: props.height,
    menubar: false,
    branding: false,
    promotion: false,
    placeholder: props.placeholder,
    plugins: 'lists advlist table searchreplace nonbreaking fullscreen visualblocks charmap',
    toolbar:
        'undo redo | fontfamily fontsize lineheight | bold italic underline | ' +
        'alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | ' +
        'table searchreplace removeformat fullscreen',
    toolbar_mode: 'wrap',
    font_family_formats:
        'Times New Roman (Surat Resmi)=Times New Roman,DejaVu Serif,Times,serif;' +
        'Arial / Sans=DejaVu Sans,Arial,Helvetica,sans-serif;' +
        'Courier=Courier New,DejaVu Sans Mono,monospace',
    font_size_formats: '9pt 10pt 10.5pt 11pt 11.5pt 12pt 14pt 16pt 18pt',
    line_height_formats: '1 1.15 1.3 1.5 1.75 2',
    table_default_attributes: { border: '0' },
    table_default_styles: { width: '100%', 'border-collapse': 'collapse' },
    content_style: documentStyle,
    paste_as_text: false,
    forced_root_block: 'p',
}));

const onEditorInit = (_evt, editor) => {
    editorInstance.value = editor;
};

const insertHtml = (html) => {
    if (editorInstance.value) {
        editorInstance.value.insertContent(html);
        emit('update:modelValue', editorInstance.value.getContent());
    } else {
        emit('update:modelValue', (props.modelValue || '') + html);
    }
};

defineExpose({ insertHtml });
</script>

<style>
/* Ensure TinyMCE menus & dialogs render above Tailwind z-50 modals */
.tox-tinymce-aux {
    z-index: 9999 !important;
}
.rich-editor-wrap .tox-tinymce {
    border: none !important;
}
</style>
