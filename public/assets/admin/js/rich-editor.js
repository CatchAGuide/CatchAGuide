/*
 * RichEditor: the admin's WYSIWYG editor (Jodit 4, MIT licence, self-hosted in public/vendor/jodit).
 *
 * Replaced CKEditor 4.17.1 from the public CDN (Jan 2027). The public API keeps CKEditor 4's shape, so the
 * admin views only renamed CKEDITOR to RichEditor:
 *
 *   RichEditor.replace('content', { height: 260, removeButtons: 'Subscript,Superscript' });
 *   RichEditor.instances.content.setData(html) / getData() / updateElement() / destroy()
 *   RichEditor.instances.content.on('change' | 'key' | 'paste' | 'blur' | 'focus', fn)
 *   RichEditor.on('instanceReady', (event) => event.editor)
 *
 * Speed: this file is tiny and loaded on every admin page; Jodit itself (~860 kB) is fetched only when a page
 * calls replace(). Until Jodit is ready an instance answers from its textarea and queues setData()/on(), so
 * callers never have to wait. Nothing loads from a CDN: the source view's HTML formatter is HtmlFormatter
 * below (Jodit would otherwise fetch js-beautify from a public CDN) and the source editor is a plain textarea
 * (instead of Ace from a public CDN), as in CKEditor 4.
 *
 * Beyond CKEditor: ImageUpload (upload, drag & drop and paste of images, stored on DO Spaces), LinkList (our
 * pages in the link dialog, suggested from the selected text), ContentCheck (SEO/accessibility hints in the status bar), DraftStore (unsent text survives a crash),
 * TypingShortcuts ("## " → heading, "- " → list), editors start only when visible, web/Google Docs paste cleanup.
 *
 * Asset URLs and the UI copy (admin.rich_editor.*) come from this script tag's data-* attributes, rendered by
 * resources/views/admin/layouts/includes/scripts.blade.php.
 */
(function (window, document) {
    'use strict';

    if (window.RichEditor) return;

    var script = document.currentScript;

    /** Loads Jodit's script and stylesheet once, on first use. */
    class AssetLoader {
        constructor(jsUrl, cssUrl) {
            this.jsUrl = jsUrl;
            this.cssUrl = cssUrl;
            this.promise = null;
        }

        load() {
            if (window.Jodit) return Promise.resolve(window.Jodit);
            if (this.promise) return this.promise;

            if (this.cssUrl && !document.querySelector('link[href="' + this.cssUrl + '"]')) {
                var link = document.createElement('link');
                link.rel = 'stylesheet';
                link.href = this.cssUrl;
                document.head.appendChild(link);
            }

            var jsUrl = this.jsUrl;
            var self = this;
            this.promise = new Promise(function (resolve, reject) {
                var tag = document.createElement('script');
                tag.src = jsUrl;
                tag.async = true;
                tag.onload = function () { window.Jodit ? resolve(window.Jodit) : reject(new Error('Jodit missing')); };
                tag.onerror = function () { reject(new Error('Could not load ' + jsUrl)); };
                document.head.appendChild(tag);
            });
            this.promise.catch(function () { self.promise = null; });
            return this.promise;
        }
    }

    /** UI copy from the server (admin.rich_editor.*), with ":name" placeholders. */
    class Messages {
        constructor(dictionary) {
            this.dictionary = dictionary || {};
        }

        get(key, replace) {
            var text = key.split('.').reduce(function (node, part) {
                return node && typeof node === 'object' ? node[part] : undefined;
            }, this.dictionary);
            if (typeof text !== 'string') text = key;
            Object.keys(replace || {}).forEach(function (name) {
                text = text.split(':' + name).join(replace[name]);
            });
            return text;
        }
    }

    /**
     * Readable HTML, the way CKEditor 4 wrote it: every block on its own line, list items and table rows
     * indented. Used for the stored value and the source view. <pre> content is never touched.
     */
    class HtmlFormatter {
        static format(html) {
            var parts = String(html == null ? '' : html).split(/(<pre\b[\s\S]*?<\/pre>)/i);
            return parts.map(function (part, index) {
                return index % 2 ? part : HtmlFormatter.formatFlow(part);
            }).join('').replace(/\n{3,}/g, '\n\n').trim();
        }

        static formatFlow(html) {
            var blocks = 'p|h[1-6]|ul|ol|li|table|thead|tbody|tfoot|tr|blockquote|div|figure|figcaption|address|hr|pre';
            return html
                .replace(new RegExp('\\s*(<(?:' + blocks + ')\\b[^>]*>)', 'gi'), '\n$1')
                .replace(new RegExp('(</(?:' + blocks + ')>|<hr\\b[^>]*>)\\s*', 'gi'), '$1\n')
                .replace(/\n(<(?:li|tr|thead|tbody|tfoot)\b)/gi, '\n\t$1')
                .replace(/\n(<\/?(?:td|th)\b)/gi, '\n\t\t$1')
                .replace(/^\n+/, '');
        }

        /** Jodit keeps an empty editor as "<p><br></p>"; store that as '' so empty fields stay empty. */
        static isEmpty(html) {
            var value = String(html == null ? '' : html);
            if (/<(img|iframe|video|audio|table|hr|embed|object)\b/i.test(value)) return false;
            return value.replace(/<[^>]*>/g, '').replace(/&nbsp;|\u00a0|\u200b/g, '').trim() === '';
        }

        /**
         * Removes editor leftovers: Jodit's temporary wrappers (data-jodit-temp, e.g. around a removed iframe),
         * <span>s without attributes (Word paste leaves them) and underlines inside links. Parsed in an inert <template>, so nothing runs.
         */
        static tidy(html) {
            var value = String(html == null ? '' : html);
            if (value.indexOf('data-jodit-temp') === -1 && value.indexOf('<span>') === -1 && value.indexOf('<u>') === -1) return value;

            var template = document.createElement('template');
            template.innerHTML = value;
            var root = template.content;
            // "a u": pasted links arrive as <a><u>text</u></a> (Google Docs); a link is underlined anyway.
            root.querySelectorAll('[data-jodit-temp], span:not([class]):not([style]):not([id]):not([lang]):not([dir]), a u').forEach(function (node) {
                if (node.attributes.length && !node.hasAttribute('data-jodit-temp')) return;
                while (node.firstChild) node.parentNode.insertBefore(node.firstChild, node);
                node.remove();
            });
            var holder = document.createElement('div');
            holder.appendChild(root);
            return holder.innerHTML;
        }

        static clean(html) {
            return HtmlFormatter.isEmpty(html) ? '' : HtmlFormatter.format(HtmlFormatter.tidy(html));
        }
    }

    /**
     * CKEditor 4's "Styles" dropdown with its default style set (the magazine uses "Inserted Text" and
     * "Formatted"). Choosing a style again removes it, as in CKEditor.
     */
    class StylesControl {
        static styles() {
            return {
                italic_title: { element: 'h2', attributes: { style: { fontStyle: 'italic' } } },
                subtitle: { element: 'h3', attributes: { style: { color: '#aaa', fontStyle: 'italic' } } },
                special_container: { element: 'div', attributes: { style: { padding: '5px 10px', background: '#eee', border: '1px solid #ccc' } } },
                marker: { element: 'span', attributes: { class: 'marker' } },
                big: { element: 'big' },
                small: { element: 'small' },
                typewriter: { element: 'tt' },
                code: { element: 'code' },
                kbd: { element: 'kbd' },
                samp: { element: 'samp' },
                var: { element: 'var' },
                del: { element: 'del' },
                ins: { element: 'ins' },
                cite: { element: 'cite' },
                q: { element: 'q' }
            };
        }

        static definition(messages) {
            var styles = StylesControl.styles();
            var list = {};
            Object.keys(styles).forEach(function (key) { list[key] = messages.get('style_names.' + key); });

            return {
                name: 'styles',
                text: messages.get('styles'),
                tooltip: messages.get('styles'),
                list: list,
                childTemplate: function (editor, key, label) {
                    var style = styles[key] || {};
                    var tag = style.element === 'h2' || style.element === 'h3' || style.element === 'div' ? 'span' : style.element;
                    return '<' + tag + ' style="margin:0;padding:0">' + label + '</' + tag + '>';
                },
                exec: function (editor, current, context) {
                    var key = context && context.control && context.control.args && context.control.args[0];
                    if (!key || !styles[key]) return false;
                    editor.s.commitStyle(styles[key]);
                    editor.synchronizeValues();
                }
            };
        }
    }

    /** CKEditor 4's "Paste as plain text" button (Ctrl+Shift+V does the same without the button). */
    class PasteTextControl {
        static definition(messages) {
            return {
                name: 'pastetext',
                icon: 'paste',
                tooltip: messages.get('paste_text'),
                exec: function (editor) {
                    if (!navigator.clipboard || !navigator.clipboard.readText) {
                        editor.message.info(messages.get('paste_text_denied'));
                        return;
                    }
                    navigator.clipboard.readText().then(function (text) {
                        var escaped = String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                        editor.s.focus();
                        editor.s.insertHTML(escaped.replace(/\r?\n/g, '<br>'));
                    }).catch(function () {
                        editor.message.info(messages.get('paste_text_denied'));
                    });
                }
            };
        }
    }

    /** After a Word paste, list items can still start with Word's bullet glyph ("·", "§", "•"); CKEditor removed it. */
    class WordListCleaner {
        static clean(root) {
            root.querySelectorAll('li').forEach(function (item) {
                var walker = item.ownerDocument.createTreeWalker(item, NodeFilter.SHOW_TEXT);
                var node = walker.nextNode();
                while (node && !node.nodeValue.trim()) node = walker.nextNode();
                if (node && /^[\u00b7\u2022\u25aa\u00a7\uf0b7][\s\u00a0]*/.test(node.nodeValue)) {
                    node.nodeValue = node.nodeValue.replace(/^[\u00b7\u2022\u25aa\u00a7\uf0b7][\s\u00a0]*/, '');
                }
            });
        }
    }

    /**
     * Image upload (CKEditor 4 standard had images by URL only). Files chosen in the image dialog, dropped on
     * the text or pasted from the clipboard go to the admin endpoint (EditorImageController: WebP, scaled to
     * 1600px, stored on DO Spaces). Each image is inserted with width/height (no layout jump), lazy loading,
     * responsive sizing and an empty alt, and the image properties open so the editor describes the picture.
     */
    class ImageUpload {
        static config(url, messages) {
            if (!url) return { insertImageAsBase64URI: false };
            var meta = document.querySelector('meta[name="csrf-token"]');

            return {
                url: url,
                insertImageAsBase64URI: false,
                imagesExtensions: ['jpg', 'jpeg', 'png', 'webp'],
                headers: {
                    'X-CSRF-TOKEN': meta ? meta.getAttribute('content') : '',
                    'X-Requested-With': 'XMLHttpRequest',
                    Accept: 'application/json'
                },
                filesVariableName: function (index) { return 'files[' + index + ']'; },
                format: 'json',
                isSuccess: function (answer) { return Boolean(answer && answer.success); },
                getMessage: function (answer) {
                    var list = answer && answer.data && answer.data.messages;
                    var text = Array.isArray(list) ? list.filter(function (item) { return typeof item === 'string'; }).join(' ') : '';
                    return text || messages.get('upload_session');
                },
                process: function (answer) { return (answer && answer.data) || {}; },
                defaultHandlerSuccess: function (data) { ImageUpload.insert(this.j || this, (data && data.files) || []); },
                error: function (error) {
                    var jodit = this.j || this;
                    var text = error && typeof error.message === 'string' && error.message.length < 300 ? error.message : '';
                    jodit.message.error(text && !/^\d{3}\b|Unauthorized|Unknown|expired/i.test(text) ? text : messages.get('upload_session'), 8000);
                }
            };
        }

        static insert(jodit, files) {
            var first = null;
            files.forEach(function (file) {
                if (!file || !file.url) return;
                var image = jodit.createInside.element('img');
                image.setAttribute('src', file.url);
                image.setAttribute('alt', '');
                if (file.width && file.height) {
                    image.setAttribute('width', String(file.width));
                    image.setAttribute('height', String(file.height));
                }
                image.setAttribute('loading', 'lazy');
                image.style.maxWidth = '100%';
                image.style.height = 'auto';
                jodit.s.insertImage(image, null, null);
                first = first || image;
            });
            jodit.synchronizeValues();
            // Ask for the alt text right away (Google and screen readers); the content check keeps reminding.
            if (first) setTimeout(function () { jodit.e.fire('openImageProperties', first); }, 60);
        }
    }

    /**
     * Our own pages in Jodit's link dialog (CKEditor had none): the URL field's dropdown lists every page the
     * sitemap lists (tours, camps, trips, destinations, target fish, magazine …; EditorLinkController), filtered
     * as you type, and "Suggested" offers the pages that share words with the selected text. Loaded once per
     * page view, when a link dialog first opens.
     */
    class LinkList {
        static options(url, messages) {
            var base = (window.Jodit && Jodit.defaultOptions && Jodit.defaultOptions.link) || {};
            var ignored = (base.suggestIgnoredWords || []).concat(LinkList.germanFillerWords());
            return {
                list: url ? function (jodit) { return LinkList.load(url, jodit, messages); } : [],
                suggestFromText: Boolean(url),
                // Jodit.atom replaces Jodit's English list instead of merging into it entry by entry.
                suggestIgnoredWords: window.Jodit && Jodit.atom ? Jodit.atom(ignored) : ignored
            };
        }

        static load(url, jodit, messages) {
            if (!LinkList.request) {
                LinkList.request = fetch(url, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                }).then(function (response) {
                    if (!response.ok) throw new Error(String(response.status));
                    return response.json();
                }).then(function (answer) {
                    return Array.isArray(answer && answer.items) ? answer.items : [];
                });
                // A failed load is tried again the next time a link dialog opens.
                LinkList.request.catch(function () { LinkList.request = null; });
            }
            return LinkList.request.catch(function () {
                jodit.message.info(messages.get('link_failed'), 6000);
                return [];
            });
        }

        // Words that don't help find a page in German link texts ("hier mehr über das Angeln in Norwegen").
        static germanFillerWords() {
            return ['der', 'die', 'das', 'den', 'dem', 'des', 'ein', 'eine', 'einen', 'einem', 'und', 'oder', 'mit',
                'für', 'von', 'vom', 'zum', 'zur', 'auf', 'aus', 'bei', 'nach', 'über', 'unter', 'unsere', 'unser',
                'unseren', 'ihre', 'ihr', 'hier', 'mehr', 'alle', 'alles', 'jetzt', 'klicken', 'lesen', 'seite',
                'siehe', 'weiter', 'weiterlesen', 'bitte', 'sie', 'wir', 'ist', 'sind', 'auch', 'noch', 'wie', 'was'];
        }
    }

    /** Jodit options that make it look and behave like the old CKEditor 4 "standard" editor. */
    class EditorConfig {
        // Two toolbar rows + status bar; corrected by measuring once the editor is visible.
        static get CHROME_HEIGHT() { return 96; }

        // CKEditor 4 standard's toolbar in its order (two rows), plus underline, sub/superscript, alignment
        // and find, which CKEditor had switched off.
        static toolbar() {
            return [
                'cut', 'copy', 'paste', 'pastetext', '|', 'undo', 'redo', '|', 'spellcheck', '|',
                'link', 'unlink', 'anchor', '|',
                'image', 'table', 'hr', 'symbols', '|',
                'find', 'fullsize', '|', 'source',
                '\n',
                'bold', 'italic', 'underline', 'strikethrough', 'subscript', 'superscript', 'eraser', '|',
                'ol', 'ul', 'outdent', 'indent', '|',
                'styles', 'paragraph', '|', 'align'
            ];
        }

        // CKEditor 4 button names (removeButtons) → Jodit button names.
        static ckeditorNames() {
            return {
                subscript: ['subscript'], superscript: ['superscript'], specialchar: ['symbols'],
                strike: ['strikethrough'], underline: ['underline'], image: ['image'], table: ['table'],
                horizontalrule: ['hr'], source: ['source'], format: ['paragraph'], link: ['link'],
                unlink: ['unlink'], anchor: ['anchor'], maximize: ['fullsize'], removeformat: ['eraser'],
                numberedlist: ['ol'], bulletedlist: ['ul'], cut: ['cut'], copy: ['copy'], paste: ['paste'],
                pastetext: ['pastetext'], styles: ['styles'], scayt: ['spellcheck'],
                pastefromword: [], blockquote: [], about: []
            };
        }

        static buttons(removeButtons) {
            var names = EditorConfig.ckeditorNames();
            var removed = [];
            String(removeButtons || '').split(',').forEach(function (name) {
                var key = name.trim().toLowerCase();
                if (key) removed = removed.concat(names[key] || [key]);
            });

            var buttons = EditorConfig.toolbar().filter(function (button) { return removed.indexOf(button) === -1; });
            // Drop separators left doubled or dangling by removed buttons.
            return buttons.filter(function (button, index) {
                if (button !== '|') return true;
                var previous = buttons[index - 1];
                var next = buttons[index + 1];
                return previous && next && previous !== '|' && previous !== '\n' && next !== '\n';
            });
        }

        // The Format dropdown: CKEditor's "Normal … Heading n … Formatted", plus Quote (CKEditor's Blockquote button).
        static formats(messages) {
            var list = { p: messages.get('normal') };
            for (var level = 1; level <= 6; level++) {
                list['h' + level] = messages.get('heading', { level: level });
            }
            list.pre = messages.get('formatted');
            list.address = messages.get('address');
            list.div = messages.get('normal_div');
            list.blockquote = messages.get('quote');
            return list;
        }

        static contentHeight(options) {
            return Number(options && options.height) || 200;
        }

        static build(options, messages, language, uploadUrl, linksUrl) {
            var buttons = EditorConfig.buttons(options.removeButtons);
            return {
                language: language,
                // CKEditor's height is the writing area (default 200px); Jodit's includes the toolbar and status bar.
                height: EditorConfig.contentHeight(options) + EditorConfig.CHROME_HEIGHT,
                minHeight: 160,
                toolbarAdaptive: false,
                toolbarSticky: false,
                buttons: buttons,
                buttonsMD: buttons,
                buttonsSM: buttons,
                buttonsXS: buttons,
                controls: {
                    // The Format box shows its current value as text ("Heading 2"), like CKEditor's Format combo.
                    paragraph: {
                        list: EditorConfig.formats(messages),
                        update: function (editor, button) {
                            var list = button.control.list || {};
                            button.state.text = list[button.state.value] || list.p || '';
                            return false;
                        }
                    },
                    styles: StylesControl.definition(messages),
                    pastetext: PasteTextControl.definition(messages)
                },
                showCharsCounter: false,
                showWordsCounter: true,
                showXPathInStatusbar: false,
                hidePoweredByJodit: true,
                // No CDN: plain-textarea source view (CKEditor 4 had the same) and our own formatter.
                sourceEditor: 'area',
                beautifyHTML: true,
                beautifyHTMLCDNUrlsJS: [],
                // Paste like CKEditor 4 (its content filter): keep headings, lists, bold, links, tables; drop the
                // fonts, sizes, colours and classes a web page or Google Docs brings along. Word markup is cleaned too.
                askBeforePasteHTML: false,
                defaultActionOnPaste: 'insert_clear_html',
                askBeforePasteFromWord: false,
                defaultActionOnPasteFromWord: 'insert_as_text',
                // Uploads go to our endpoint; never base64 inside the content. Images by URL keep their own size.
                uploader: ImageUpload.config(uploadUrl, messages),
                imageDefaultWidth: null,
                link: Object.assign(
                    { noFollowCheckbox: true, openInNewTabCheckbox: true, modeClassName: false },
                    LinkList.options(linksUrl, messages)
                ),
                disablePlugins: ['ai-assistant', 'speech-recognize', 'powered-by-jodit', 'about', 'print', 'preview']
            };
        }
    }

    /**
     * Content check in the status bar, in plain words for non-technical editors (it never blocks saving):
     *  - heading outline ("Headings: H2 × 3, H3 × 5"), H1 inside the content, skipped levels;
     *  - images without alt text; links with http://, without an address, with vague text ("hier", "click here");
     *  - links to our own site that carry ?parameters (project SEO rule: link the clean page address);
     *  - reading time next to Jodit's word count.
     * A click on "n hints" lists them; a click on a hint selects the element in the text.
     */
    class ContentCheck {
        constructor(jodit, messages) {
            this.jodit = jodit;
            this.messages = messages;
            this.issues = [];

            this.outline = this.item('rich-editor-outline');
            this.hints = this.item('rich-editor-hints');
            this.hints.style.cursor = 'pointer';
            this.hints.setAttribute('role', 'button');
            this.hints.tabIndex = 0;
            this.reading = this.item('rich-editor-reading');
            jodit.statusbar.append(this.outline);
            jodit.statusbar.append(this.hints);
            jodit.statusbar.append(this.reading, true);

            this.panel = document.createElement('ul');
            this.panel.className = 'rich-editor-hint-list';
            this.panel.hidden = true;
            jodit.container.appendChild(this.panel);

            var self = this;
            var toggle = function () { self.panel.hidden = !self.panel.hidden || !self.issues.length; };
            this.hints.addEventListener('click', toggle);
            this.hints.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); toggle(); }
            });

            var timer = null;
            jodit.events.on('change', function () {
                clearTimeout(timer);
                timer = setTimeout(function () { self.update(); }, 300);
            });
            this.update();
        }

        item(className) {
            var node = document.createElement('div');
            node.className = 'rich-editor-status ' + className;
            return node;
        }

        update() {
            var root = this.jodit.editor;
            this.renderOutline(root);
            this.issues = this.findIssues(root);
            this.renderHints();
            var words = (root.textContent || '').trim().split(/\s+/).filter(Boolean).length;
            this.reading.textContent = words >= 150 ? this.messages.get('reading_time', { minutes: Math.max(1, Math.round(words / 200)) }) : '';
        }

        renderOutline(root) {
            var headings = Array.prototype.slice.call(root.querySelectorAll('h1,h2,h3,h4,h5,h6'));
            if (!headings.length) {
                this.outline.textContent = this.messages.get('outline_none');
                return;
            }
            var counts = {};
            headings.forEach(function (heading) {
                var level = heading.tagName.charAt(1);
                counts[level] = (counts[level] || 0) + 1;
            });
            this.outline.textContent = this.messages.get('outline', {
                list: Object.keys(counts).sort().map(function (level) { return 'H' + level + ' × ' + counts[level]; }).join(', ')
            });
        }

        findIssues(root) {
            var messages = this.messages;
            var issues = [];
            var add = function (node, key, replace) { issues.push({ node: node, text: messages.get(key, replace) }); };

            // An H1 in the content is the bigger problem (the page title is already the H1).
            var previous = 0;
            root.querySelectorAll('h1,h2,h3,h4,h5,h6').forEach(function (heading) {
                var level = Number(heading.tagName.charAt(1));
                if (level === 1) add(heading, 'h1_warning');
                else if (previous && level > previous + 1) {
                    add(heading, 'skip_warning', { from: 'H' + previous, to: 'H' + level, expected: 'H' + (previous + 1) });
                }
                previous = level;
            });

            root.querySelectorAll('img').forEach(function (image) {
                if (!(image.getAttribute('alt') || '').trim()) add(image, 'check_image_alt');
            });

            var vague = /^(hier|here|click here|klicken sie hier|hier klicken|mehr|more|read more|weiterlesen|link|this|dies|diese seite)$/i;
            root.querySelectorAll('a').forEach(function (link) {
                if (!link.hasAttribute('href') && (link.id || link.name)) return; // an anchor target
                var href = (link.getAttribute('href') || '').trim();
                var text = (link.textContent || '').trim();
                if (!href || href === '#') { add(link, 'check_link_empty', { text: text || '…' }); return; }
                if (/^http:\/\//i.test(href)) add(link, 'check_link_http', { text: text || href });
                if (ContentCheck.isOwnSite(href) && /\?./.test(href.split('#')[0])) add(link, 'check_link_params', { text: text || href });
                if (text && vague.test(text)) add(link, 'check_link_text', { text: text });
            });
            return issues;
        }

        static isOwnSite(href) {
            if (/^(mailto|tel|javascript|data):/i.test(href)) return false;
            if (/^(\/(?!\/)|\?|#)/.test(href)) return true;
            var match = href.match(/^(?:https?:)?\/\/([^/?#]+)/i);
            if (!match) return true; // relative path
            var host = match[1].toLowerCase().replace(/^www\./, '');
            return /(^|\.)catchaguide\.(com|de)$/.test(host) || host === window.location.host.toLowerCase().replace(/^www\./, '');
        }

        renderHints() {
            var count = this.issues.length;
            this.hints.textContent = count ? '⚠ ' + this.messages.get(count === 1 ? 'check_one' : 'check_many', { count: count })
                : '✓ ' + this.messages.get('check_ok');
            this.hints.classList.toggle('is-warning', count > 0);

            var jodit = this.jodit;
            this.panel.textContent = '';
            this.issues.forEach(function (issue) {
                var entry = document.createElement('li');
                entry.textContent = issue.text;
                entry.addEventListener('click', function () {
                    if (!issue.node.isConnected) return;
                    jodit.s.focus();
                    jodit.s.select(issue.node);
                    issue.node.scrollIntoView({ block: 'nearest' });
                });
                this.panel.appendChild(entry);
            }, this);
            if (!count) this.panel.hidden = true;
        }
    }

    /**
     * Keeps a copy of unsent text in the browser (localStorage) so a crash, a closed tab or an expired session
     * doesn't lose it. On the next visit a bar offers Restore / Discard; nothing is restored by itself. Off in
     * pop-ups (the reply modals are reused for different people) and once a page script loads other content
     * with setData() (it manages the field itself then). Cleared when the form is submitted.
     */
    class DraftStore {
        constructor(instance) {
            this.instance = instance;
            this.key = 'cag.richEditor.draft:' + window.location.pathname + ':' + instance.name;
            this.active = DraftStore.supported() && instance.options.draft !== false && !instance.element.closest('.modal, dialog');
            this.initial = null;
            this.timer = null;
            this.bar = null;
        }

        static supported() {
            try {
                var probe = 'cag.richEditor.probe';
                window.localStorage.setItem(probe, '1');
                window.localStorage.removeItem(probe);
                return true;
            } catch (error) {
                return false;
            }
        }

        start() {
            if (!this.active) return;
            var self = this;
            this.initial = this.instance.getData();
            this.offerRestore();
            this.instance.jodit.events.on('change', function () {
                clearTimeout(self.timer);
                self.timer = setTimeout(function () { self.save(); }, 800);
            });
        }

        save() {
            if (!this.active || !this.instance.jodit) return;
            var html = this.instance.getData();
            if (html === this.initial) this.clear();
            else window.localStorage.setItem(this.key, JSON.stringify({ html: html, at: Date.now() }));
        }

        read() {
            try { return JSON.parse(window.localStorage.getItem(this.key) || 'null'); } catch (error) { return null; }
        }

        clear() {
            if (DraftStore.supported()) window.localStorage.removeItem(this.key);
            if (this.bar) { this.bar.remove(); this.bar = null; }
        }

        stop() {
            this.active = false;
            clearTimeout(this.timer);
            this.clear();
        }

        offerRestore() {
            var draft = this.read();
            var week = 7 * 24 * 3600 * 1000;
            if (!draft || typeof draft.html !== 'string' || Date.now() - draft.at > week || draft.html === this.initial) {
                if (draft) this.clear();
                return;
            }

            var self = this;
            var messages = this.instance.registry.messages;
            var when = new Date(draft.at).toLocaleString(this.instance.registry.language === 'de' ? 'de-DE' : 'en-GB',
                { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });

            this.bar = document.createElement('div');
            this.bar.className = 'rich-editor-draft';
            var text = document.createElement('span');
            text.textContent = messages.get('draft_found', { time: when });
            var restore = document.createElement('button');
            restore.type = 'button';
            restore.className = 'rich-editor-draft__restore';
            restore.textContent = messages.get('draft_restore');
            var discard = document.createElement('button');
            discard.type = 'button';
            discard.className = 'rich-editor-draft__discard';
            discard.textContent = messages.get('draft_discard');
            this.bar.append(text, restore, discard);
            this.instance.jodit.container.insertAdjacentElement('beforebegin', this.bar);

            restore.addEventListener('click', function () {
                self.instance.jodit.value = draft.html;
                self.instance.jodit.synchronizeValues();
                self.bar.remove();
                self.bar = null;
            });
            discard.addEventListener('click', function () { self.clear(); });
        }
    }

    /**
     * Formatting while typing, as in Word and Google Docs: at the start of a paragraph "## " → Heading 2
     * (# to ######), "- " or "* " → bullet list, "1. " → numbered list, "> " → quote. Ctrl+Z undoes it.
     */
    class TypingShortcuts {
        static patterns() {
            return [
                { test: /^(#{1,6})$/, apply: function (jodit, match) { jodit.execCommand('formatBlock', false, 'h' + match[1].length); } },
                { test: /^[-*]$/, apply: function (jodit) { jodit.execCommand('insertUnorderedList'); } },
                { test: /^1[.)]$/, apply: function (jodit) { jodit.execCommand('insertOrderedList'); } },
                { test: /^>$/, apply: function (jodit) { jodit.execCommand('formatBlock', false, 'blockquote'); } }
            ];
        }

        static bind(jodit) {
            jodit.events.on('keydown', function (event) {
                if (event.key !== ' ' || event.ctrlKey || event.metaKey || event.altKey) return;
                var selection = jodit.ew.getSelection();
                if (!selection || !selection.rangeCount || !selection.isCollapsed) return;

                var range = selection.getRangeAt(0);
                var start = range.startContainer;
                // First line of an empty editor: the text sits right in the editing area, not in a paragraph yet.
                if (start.nodeType === 3 && start.parentNode === jodit.editor) {
                    var offset = range.startOffset;
                    var paragraph = jodit.ed.createElement('p');
                    jodit.editor.insertBefore(paragraph, start);
                    paragraph.appendChild(start);
                    range = jodit.ed.createRange();
                    range.setStart(start, offset);
                    range.collapse(true);
                    selection.removeAllRanges();
                    selection.addRange(range);
                }
                var block = range.startContainer.nodeType === 1 ? range.startContainer : range.startContainer.parentNode;
                block = block && block.closest ? block.closest('p, div') : null;
                if (!block || !jodit.editor.contains(block) || block === jodit.editor || block.closest('li, td, th, pre')) return;

                var before = jodit.ed.createRange();
                before.setStart(block, 0);
                before.setEnd(range.startContainer, range.startOffset);
                var typed = before.toString();

                var patterns = TypingShortcuts.patterns();
                for (var i = 0; i < patterns.length; i++) {
                    var match = typed.match(patterns[i].test);
                    if (!match) continue;
                    event.preventDefault();
                    before.deleteContents();
                    if (!block.textContent.length && !block.querySelector('br,img')) block.appendChild(jodit.ed.createElement('br'));
                    jodit.s.setCursorIn(block, true);
                    patterns[i].apply(jodit, match);
                    jodit.synchronizeValues();
                    return false;
                }
            });
        }
    }

    /** One editor. Works before Jodit has loaded: reads and writes go to the textarea, events are queued. */
    class RichEditorInstance {
        constructor(registry, name, element, options) {
            this.registry = registry;
            this.name = name;
            this.element = element;
            this.options = options || {};
            this.jodit = null;
            this.destroyed = false;
            this.queuedEvents = [];
            this.required = element.required;
            this.requiredMessage = null;
            this.drafts = new DraftStore(this);

            // Reserve the editor's space so the page doesn't jump when Jodit mounts.
            element.style.visibility = 'hidden';
            element.style.minHeight = (EditorConfig.contentHeight(this.options) + EditorConfig.CHROME_HEIGHT) + 'px';

            // A hidden required textarea blocks the submit without a visible message; validate ourselves.
            if (this.required) element.required = false;
            this.bindForm();
        }

        mount(Jodit) {
            if (this.destroyed) return;
            var self = this;
            var messages = this.registry.messages;

            this.element.style.visibility = '';
            this.element.style.minHeight = '';
            var uploadUrl = this.options.upload === false ? null : this.registry.uploadUrl;
            var linksUrl = this.options.linkList === false ? null : this.registry.linksUrl;
            this.jodit = Jodit.make(this.element, EditorConfig.build(this.options, messages, this.registry.language, uploadUrl, linksUrl));
            // Jodit's own value (and so the textarea it keeps in sync) is the cleaned, formatted HTML. Registered
            // after Jodit's plugins, so it sees their output.
            this.jodit.events.on('afterGetValueFromEditor', function (data) { data.value = HtmlFormatter.clean(data.value); });
            this.jodit.events.on('afterPaste', function () {
                WordListCleaner.clean(self.jodit.editor);
                self.jodit.synchronizeValues();
            });
            this.queuedEvents.forEach(function (entry) { self.attach(entry.name, entry.fn); });
            this.queuedEvents = [];
            new ContentCheck(this.jodit, messages);
            TypingShortcuts.bind(this.jodit);
            this.fitHeight();
            this.jodit.synchronizeValues();
            this.drafts.start();
        }

        whenVisible(callback) {
            if (this.destroyed) return;
            if (!('IntersectionObserver' in window)) { callback(); return; }
            var self = this;
            this.observer = new IntersectionObserver(function (entries) {
                if (!entries.some(function (entry) { return entry.isIntersecting; })) return;
                self.observer.disconnect();
                self.observer = null;
                callback();
            }, { rootMargin: '600px 0px' });
            this.observer.observe(this.element);
        }

        /** Makes the writing area exactly the requested height (the toolbar can wrap on narrow screens). */
        fitHeight() {
            var container = this.jodit.container;
            var workplace = this.jodit.workplace;
            if (!container.offsetParent || !workplace) return;
            var chrome = container.offsetHeight - workplace.offsetHeight;
            if (chrome > 0 && chrome !== EditorConfig.CHROME_HEIGHT) {
                this.jodit.e.fire('setHeight', EditorConfig.contentHeight(this.options) + chrome);
            }
        }

        fail() {
            this.element.style.visibility = '';
            this.element.style.minHeight = '';
            if (this.required) this.element.required = true;
            var note = document.createElement('div');
            note.className = 'form-text text-warning';
            note.textContent = this.registry.messages.get('load_failed');
            this.element.insertAdjacentElement('afterend', note);
        }

        getData() {
            return this.jodit ? this.jodit.value : this.element.value;
        }

        setData(html) {
            var value = html == null ? '' : String(html);
            this.drafts.stop();
            if (this.jodit) {
                this.jodit.value = value;
                this.jodit.synchronizeValues();
            } else {
                this.element.value = value;
            }
        }

        updateElement() {
            if (this.jodit) this.jodit.synchronizeValues();
        }

        on(name, fn) {
            if (this.jodit) this.attach(name, fn);
            else this.queuedEvents.push({ name: name, fn: fn });
        }

        attach(name, fn) {
            var self = this;
            var events = { change: 'change', key: 'keyup', paste: 'afterPaste', blur: 'blur', focus: 'focus' };
            this.jodit.events.on(events[name] || name, function () { fn({ editor: self, name: name }); });
        }

        focus() {
            if (this.jodit) this.jodit.selection.focus();
            else this.element.focus();
        }

        destroy() {
            this.destroyed = true;
            clearTimeout(this.drafts.timer);
            this.drafts.active = false;
            if (this.observer) { this.observer.disconnect(); this.observer = null; }
            if (this.jodit) {
                this.updateElement();
                this.jodit.destruct();
                this.jodit = null;
            }
            this.element.style.visibility = '';
            this.element.style.minHeight = '';
            if (this.required) this.element.required = true;
            delete this.registry.instances[this.name];
        }

        bindForm() {
            var form = this.element.form;
            if (!form || form.__richEditorBound) return;
            form.__richEditorBound = true;
            var registry = this.registry;

            // Capture phase: runs before the page's own submit handlers, so they see synced textareas.
            form.addEventListener('submit', function (event) {
                var missing = null;
                registry.each(function (instance) {
                    if (instance.element.form !== form) return;
                    instance.updateElement();
                    if (!missing && instance.required && HtmlFormatter.isEmpty(instance.getData())) missing = instance;
                });
                if (missing) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    missing.showRequired();
                    return;
                }
                registry.each(function (instance) {
                    if (instance.element.form === form) instance.drafts.stop();
                });
            }, true);
        }

        showRequired() {
            var container = this.jodit ? this.jodit.container : this.element;
            container.style.outline = '2px solid #dc3545';
            if (!this.requiredMessage) {
                this.requiredMessage = document.createElement('div');
                this.requiredMessage.className = 'invalid-feedback d-block';
                this.requiredMessage.textContent = this.registry.messages.get('required');
                container.insertAdjacentElement('afterend', this.requiredMessage);
                var self = this;
                this.on('change', function () {
                    if (HtmlFormatter.isEmpty(self.getData())) return;
                    container.style.outline = '';
                    if (self.requiredMessage) self.requiredMessage.remove();
                    self.requiredMessage = null;
                });
            }
            this.focus();
        }
    }

    /** The global RichEditor: the registry of instances, with CKEditor 4's replace()/instances/on(). */
    class RichEditorRegistry {
        constructor(loader, messages, language, uploadUrl, linksUrl) {
            this.loader = loader;
            this.uploadUrl = uploadUrl || null;
            this.linksUrl = linksUrl || null;
            this.messages = messages;
            this.language = language;
            this.instances = {};
            this.listeners = {};
            this.prepared = false;
        }

        replace(target, options) {
            var element = this.resolve(target);
            if (!element) {
                console.warn('RichEditor: no textarea for', target);
                return null;
            }

            var name = element.id || element.name || ('editor' + (Object.keys(this.instances).length + 1));
            if (this.instances[name]) return this.instances[name];

            var instance = new RichEditorInstance(this, name, element, options);
            this.instances[name] = instance;

            var self = this;
            this.loader.load().then(function (Jodit) {
                self.prepare(Jodit);
                // Editors in closed pop-ups, hidden tabs or far down the page start when they come into view.
                instance.whenVisible(function () {
                    instance.mount(Jodit);
                    if (!instance.destroyed) self.fire('instanceReady', { editor: instance, name: 'instanceReady' });
                });
            }).catch(function (error) {
                console.error('RichEditor:', error);
                instance.fail();
            });

            return instance;
        }

        on(name, fn) {
            (this.listeners[name] = this.listeners[name] || []).push(fn);
        }

        each(fn) {
            var instances = this.instances;
            Object.keys(instances).forEach(function (key) { fn(instances[key]); });
        }

        fire(name, payload) {
            (this.listeners[name] || []).forEach(function (fn) {
                try { fn(payload); } catch (error) { console.error(error); }
            });
        }

        resolve(target) {
            if (!target) return null;
            if (typeof target !== 'string') return target;
            return document.getElementById(target)
                || document.querySelector('textarea[name="' + target.replace(/"/g, '\\"') + '"]');
        }

        // Once per page, when Jodit is there: our formatter serves its source view (no js-beautify from a CDN).
        prepare() {
            if (this.prepared) return;
            this.prepared = true;
            if (typeof window.html_beautify !== 'function') window.html_beautify = HtmlFormatter.format;

            var style = document.createElement('style');
            style.textContent = [
                '.jodit-toolbar-button_paragraph .jodit-toolbar-button__icon{display:none}',
                '.jodit-toolbar-button_paragraph .jodit-toolbar-button__text{min-width:6.5em;text-align:left}',
                '.jodit-toolbar-button_styles .jodit-toolbar-button__text{min-width:4.5em;text-align:left}',
                // CKEditor 4 edited inside an iframe with its own neutral stylesheet, so admin CSS never reached the
                // content. Jodit edits inline: give the writing area the same neutral typography.
                '.jodit-wysiwyg{font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#333}',
                '.jodit-wysiwyg h1,.jodit-wysiwyg h2,.jodit-wysiwyg h3,.jodit-wysiwyg h4,.jodit-wysiwyg h5,.jodit-wysiwyg h6'
                    + '{font-weight:700;line-height:1.3;margin:1em 0 .5em;color:#222}',
                '.jodit-wysiwyg h1{font-size:2em}.jodit-wysiwyg h2{font-size:1.5em}.jodit-wysiwyg h3{font-size:1.25em}',
                '.jodit-wysiwyg h4{font-size:1.1em}.jodit-wysiwyg h5{font-size:1em}.jodit-wysiwyg h6{font-size:.9em}',
                '.jodit-wysiwyg p,.jodit-wysiwyg ul,.jodit-wysiwyg ol{margin:0 0 .8em}',
                '.jodit-wysiwyg ul,.jodit-wysiwyg ol{padding-left:2em}',
                '.jodit-wysiwyg a{color:#0782c1;text-decoration:underline}',
                '.jodit-wysiwyg blockquote{border-left:4px solid #ccc;margin:0 0 .8em;padding:2px 12px;font-style:italic}',
                '.jodit-wysiwyg pre{white-space:pre-wrap;background:#f6f8fa;padding:8px;border-radius:4px;font-size:13px}',
                '.jodit-wysiwyg .marker{background:#ff0}',
                '.jodit-wysiwyg table{border-collapse:collapse}.jodit-wysiwyg td,.jodit-wysiwyg th{border:1px solid #ccc;padding:4px 6px}',
                // Status bar items, the hint list and the draft bar.
                '.rich-editor-status{font-size:12px;line-height:20px;padding:0 8px;white-space:nowrap;text-transform:none}',
                '.rich-editor-hints{color:#15803d}.rich-editor-hints.is-warning{color:#b45309;text-decoration:underline dotted}',
                '.rich-editor-hint-list{list-style:none;margin:0;padding:4px 0;border-top:1px solid #e5e7eb;background:#fffbeb;font-size:12px;max-height:160px;overflow:auto}',
                '.rich-editor-hint-list li{padding:3px 10px;cursor:pointer;color:#92400e}.rich-editor-hint-list li:hover{background:#fef3c7}',
                '.rich-editor-draft{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0 0 6px;padding:6px 10px;border:1px solid #bfdbfe;background:#eff6ff;border-radius:6px;font-size:13px;color:#1e3a8a}',
                '.rich-editor-draft button{border:1px solid currentColor;background:#fff;border-radius:4px;padding:1px 10px;font-size:12px;color:inherit;cursor:pointer}',
                '.rich-editor-draft .rich-editor-draft__restore{background:#1d4ed8;border-color:#1d4ed8;color:#fff}'
            ].join('');
            document.head.appendChild(style);
        }
    }

    function readJson(value) {
        try { return JSON.parse(value || '{}'); } catch (error) { return {}; }
    }

    var dataset = (script && script.dataset) || {};
    var language = (document.documentElement.lang || 'en').slice(0, 2).toLowerCase() === 'de' ? 'de' : 'en';

    window.RichEditor = new RichEditorRegistry(
        new AssetLoader(dataset.joditJs || '/vendor/jodit/jodit.fat.min.js', dataset.joditCss || '/vendor/jodit/jodit.fat.min.css'),
        new Messages(readJson(dataset.i18n)),
        language,
        dataset.uploadUrl,
        dataset.linksUrl
    );
    window.RichEditor.HtmlFormatter = HtmlFormatter;
})(window, document);
