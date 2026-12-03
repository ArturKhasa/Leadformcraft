import { h } from 'vue';

const MARK_TAGS = { B: 'bold', STRONG: 'bold', I: 'italic', EM: 'italic', U: 'underline', S: 'strike', STRIKE: 'strike', DEL: 'strike' };
const SAFE_HREF = /^(https?:\/\/|mailto:|tel:)/i;

export function emptyDoc() {
    return { type: 'doc', content: [] };
}

/* ---------- DOM редактора -> документ ---------- */

function inlineNodes(node, marks, out) {
    for (const child of node.childNodes) {
        if (child.nodeType === Node.TEXT_NODE) {
            const text = child.textContent.replace(/​/g, '');
            if (text) {
                out.push(marks.length ? { type: 'text', text, marks: marks.map((mark) => ({ ...mark })) } : { type: 'text', text });
            }
            continue;
        }

        if (child.nodeType !== Node.ELEMENT_NODE) {
            continue;
        }

        if (child.tagName === 'BR') {
            out.push({ type: 'hardBreak' });
            continue;
        }

        let next = marks;
        const markType = MARK_TAGS[child.tagName];

        if (markType && !marks.some((mark) => mark.type === markType)) {
            next = [...marks, { type: markType }];
        } else if (child.tagName === 'A' && SAFE_HREF.test(child.getAttribute('href') ?? '') && !marks.some((mark) => mark.type === 'link')) {
            next = [...marks, { type: 'link', attrs: { href: child.getAttribute('href') } }];
        }

        inlineNodes(child, next, out);
    }

    return out;
}

function trimBreaks(content) {
    while (content.length && content[content.length - 1].type === 'hardBreak') {
        content.pop();
    }
    return content;
}

function paragraph(node) {
    return { type: 'paragraph', content: trimBreaks(inlineNodes(node, [], [])) };
}

function list(node) {
    const items = [...node.children]
        .filter((child) => child.tagName === 'LI')
        .map((item) => ({ type: 'listItem', content: [paragraph(item)] }));

    return { type: node.tagName === 'OL' ? 'orderedList' : 'bulletList', content: items };
}

export function domToDoc(root) {
    const content = [];
    let loose = null;

    const flush = () => {
        if (loose) {
            content.push(paragraph(loose));
            loose = null;
        }
    };

    for (const child of root.childNodes) {
        const tag = child.nodeType === Node.ELEMENT_NODE ? child.tagName : null;

        if (tag === 'P' || tag === 'DIV') {
            flush();
            content.push(paragraph(child));
        } else if (tag === 'H2' || tag === 'H3') {
            flush();
            content.push({ type: 'heading', attrs: { level: Number(tag[1]) }, content: inlineNodes(child, [], []) });
        } else if (tag === 'UL' || tag === 'OL') {
            flush();
            content.push(list(child));
        } else {
            loose ??= document.createElement('p');
            loose.appendChild(child.cloneNode(true));
        }
    }

    flush();

    const isBlank = content.every((node) => node.type === 'paragraph' && node.content.length === 0);

    return { type: 'doc', content: isBlank ? [] : content };
}

/* ---------- документ -> HTML для начального содержимого редактора ---------- */

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
}

const MARK_HTML = { bold: 'b', italic: 'i', underline: 'u', strike: 's' };

function nodeToHtml(node) {
    switch (node.type) {
        case 'text': {
            let html = escapeHtml(node.text);
            for (const mark of node.marks ?? []) {
                if (mark.type === 'link' && SAFE_HREF.test(mark.attrs?.href ?? '')) {
                    html = `<a href="${escapeHtml(mark.attrs.href)}">${html}</a>`;
                } else if (MARK_HTML[mark.type]) {
                    html = `<${MARK_HTML[mark.type]}>${html}</${MARK_HTML[mark.type]}>`;
                }
            }
            return html;
        }
        case 'hardBreak':
            return '<br>';
        case 'paragraph':
            return `<p>${childrenToHtml(node) || '<br>'}</p>`;
        case 'heading':
            return `<h${node.attrs?.level === 3 ? 3 : 2}>${childrenToHtml(node)}</h${node.attrs?.level === 3 ? 3 : 2}>`;
        case 'bulletList':
            return `<ul>${childrenToHtml(node)}</ul>`;
        case 'orderedList':
            return `<ol>${childrenToHtml(node)}</ol>`;
        case 'listItem':
            return `<li>${(node.content ?? []).map((child) => (child.type === 'paragraph' ? childrenToHtml(child) : nodeToHtml(child))).join('')}</li>`;
        default:
            return '';
    }
}

function childrenToHtml(node) {
    return (node.content ?? []).map(nodeToHtml).join('');
}

export function docToHtml(doc) {
    return childrenToHtml(doc ?? emptyDoc());
}

/* ---------- документ -> виртуальные узлы Vue (без v-html) ---------- */

const MARK_VNODE = { bold: 'strong', italic: 'em', underline: 'u', strike: 's' };

function renderNode(node, key) {
    const children = () => (node.content ?? []).map(renderNode);

    switch (node.type) {
        case 'text':
            return (node.marks ?? []).reduce((vnode, mark) => {
                if (mark.type === 'link' && SAFE_HREF.test(mark.attrs?.href ?? '')) {
                    return h('a', { href: mark.attrs.href, target: '_blank', rel: 'noopener noreferrer nofollow' }, [vnode]);
                }
                return MARK_VNODE[mark.type] ? h(MARK_VNODE[mark.type], null, [vnode]) : vnode;
            }, node.text);
        case 'hardBreak':
            return h('br', { key });
        case 'paragraph':
            return h('p', { key }, children());
        case 'heading':
            return h(node.attrs?.level === 3 ? 'h3' : 'h2', { key }, children());
        case 'bulletList':
            return h('ul', { key }, children());
        case 'orderedList':
            return h('ol', { key }, children());
        case 'listItem':
            return h('li', { key }, children());
        default:
            return null;
    }
}

export function RichTextView(props) {
    return h('div', { class: 'rich-text' }, (props.doc?.content ?? []).map(renderNode));
}

RichTextView.props = { doc: { type: Object, default: null } };
