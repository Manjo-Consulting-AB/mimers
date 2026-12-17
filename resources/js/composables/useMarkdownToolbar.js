/*
 * Verktygsradens logik — M167 · issue 2483 ·
 * [[ADR-0127 Anteckningens verktyg]] § 2.
 *
 * Composablen skriver Markdown i ett `<textarea>` och känner inte till
 * anteckningen: den får fältets ref och en `onChange(nextValue)` som anroparen
 * använder som en tangenttryckning. Ingen paket — bara tecken in i fältet.
 *
 * **Ångra i ett steg** (krav 2): texten läggs in med
 * `document.execCommand('insertText')` efter att markeringen är satt, så att
 * webbläsarens ångra-historik registrerar ändringen. Returnerar anropet
 * `false`, eller saknas det, används `setRangeText()` och ett `input`-event.
 * `field.value` skrivs aldrig över direkt.
 *
 * **Markeringen** (krav 3) sätts om efter varje ändring: inlindad text är
 * fortsatt markerad, och utan markering står markören mellan tecknen.
 *
 * **Av lika väl som på** (krav 4) och **flera rader** (krav 5): se `wrap` och
 * `prefixLines`.
 *
 * @param {{
 *   field: import('vue').Ref<HTMLTextAreaElement|null>,
 *   onChange?: (next: string) => void,
 *   refreshSuggestions?: () => void,
 * }} options
 */
export function useMarkdownToolbar({ field, onChange = () => {}, refreshSuggestions = () => {} }) {
    /*
     * Byter `value[start, end)` mot `text` och markerar `[selStart, selEnd)`.
     */
    function replace(element, start, end, text, selStart, selEnd) {
        element.focus();
        element.setSelectionRange(start, end);

        let done = false;

        // Tom text: execCommand kan returnera true utan att radera något.
        try {
            done = text !== '' && typeof document.execCommand === 'function'
                && document.execCommand('insertText', false, text) === true;
        } catch {
            done = false;
        }

        if (! done) {
            element.setRangeText(text, start, end, 'end');
            element.dispatchEvent(new Event('input', { bubbles: true }));
        }

        element.setSelectionRange(selStart, selEnd);
        onChange(element.value);
    }

    /*
     * Lindar in markeringen i `before`/`after`, eller tar bort dem när de redan
     * står precis utanför eller innanför markeringen.
     */
    function wrap(before, after = before) {
        const element = field.value;

        if (! element) {
            return;
        }

        const value = element.value;
        const start = element.selectionStart;
        const end = element.selectionEnd;
        const selected = value.slice(start, end);

        // Tecknen står precis utanför markeringen.
        if (
            start >= before.length
            && value.slice(start - before.length, start) === before
            && value.slice(end, end + after.length) === after
        ) {
            replace(element, start - before.length, end + after.length, selected, start - before.length, end - before.length);

            return;
        }

        // Tecknen står precis innanför markeringen.
        if (
            selected.length >= before.length + after.length
            && selected.startsWith(before)
            && selected.endsWith(after)
        ) {
            const inner = selected.slice(before.length, selected.length - after.length);

            replace(element, start, end, inner, start, start + inner.length);

            return;
        }

        replace(element, start, end, before + selected + after, start + before.length, start + before.length + selected.length);
    }

    /*
     * Sätter ett prefix först på varje rad som markeringen rör, eller tar bort
     * det från alla när alla redan har det. `has(line)` svarar på om en rad har
     * prefixet, `strip(line)` ger raden utan det och `make(index)` ger prefixet
     * för den index:te raden. Tomma rader hoppas över så länge någon rad har text.
     */
    function prefixLines({ has, strip, make }) {
        const element = field.value;

        if (! element) {
            return;
        }

        const value = element.value;
        const start = element.selectionStart;
        const end = element.selectionEnd;

        const lineStart = start === 0 ? 0 : value.lastIndexOf('\n', start - 1) + 1;

        // En markering som slutar precis efter ett radbrott rör inte raden efter.
        const reach = end > start && value[end - 1] === '\n' ? end - 1 : end;
        const found = value.indexOf('\n', reach);
        const lineEnd = found === -1 ? value.length : found;

        const lines = value.slice(lineStart, lineEnd).split('\n');
        const skipBlank = lines.some((line) => line.trim() !== '');
        const touched = lines.filter((line) => ! skipBlank || line.trim() !== '');
        const remove = touched.every(has);

        let count = 0;
        let firstDelta = null;
        let total = 0;

        const next = lines.map((line) => {
            if (skipBlank && line.trim() === '') {
                return line;
            }

            const changed = remove ? strip(line) : make(count) + (has(line) ? strip(line) : line);
            const delta = changed.length - line.length;

            count += 1;
            firstDelta ??= delta;
            total += delta;

            return changed;
        });

        const selStart = Math.max(lineStart, start + (firstDelta ?? 0));
        const selEnd = Math.max(selStart, end + total);

        replace(element, lineStart, lineEnd, next.join('\n'), selStart, selEnd);
    }

    const CHECKLIST = /^- \[[ xX]\] /;
    const BULLET = /^- (?!\[[ xX]\] )/;
    const NUMBERED = /^\d+\. /;

    function bold() {
        wrap('**');
    }

    function italic() {
        wrap('_');
    }

    function strikethrough() {
        wrap('~~');
    }

    function heading() {
        prefixLines({
            has: (line) => line.startsWith('## '),
            strip: (line) => line.slice(3),
            make: () => '## ',
        });
    }

    function bulletList() {
        prefixLines({
            has: (line) => BULLET.test(line),
            strip: (line) => line.slice(2),
            make: () => '- ',
        });
    }

    function numberedList() {
        prefixLines({
            has: (line) => NUMBERED.test(line),
            strip: (line) => line.replace(NUMBERED, ''),
            make: (index) => `${index + 1}. `,
        });
    }

    function checklist() {
        prefixLines({
            has: (line) => CHECKLIST.test(line),
            strip: (line) => line.replace(CHECKLIST, ''),
            make: () => '- [ ] ',
        });
    }

    /*
     * `[markering](url)` med `url` markerad. Utan markering `[](url)` med
     * markören mellan hakparenteserna.
     */
    function link() {
        const element = field.value;

        if (! element) {
            return;
        }

        const start = element.selectionStart;
        const end = element.selectionEnd;
        const selected = element.value.slice(start, end);
        const text = `[${selected}](url)`;

        if (selected === '') {
            replace(element, start, end, text, start + 1, start + 1);

            return;
        }

        const urlStart = start + selected.length + 3;

        replace(element, start, end, text, urlStart, urlStart + 3);
    }

    /*
     * `[[` vid markören, och listan öppnas som när användaren skriver `[[`
     * själv ([[ADR-0117 Länkar mellan items i anteckningen]] § 7).
     */
    function itemLink() {
        const element = field.value;

        if (! element) {
            return;
        }

        const end = element.selectionEnd;

        replace(element, end, end, '[[', end + 2, end + 2);
        refreshSuggestions();
    }

    /*
     * Kortkommandona: Ctrl/Cmd+B, I och K. `true` betyder att trycket
     * hanterades här.
     *
     * @returns {boolean}
     */
    function onKeydown(event) {
        if (! (event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey) {
            return false;
        }

        const actions = { b: bold, i: italic, k: link };
        const action = actions[String(event.key).toLowerCase()];

        if (action === undefined) {
            return false;
        }

        event.preventDefault();
        action();

        return true;
    }

    return {
        bold,
        italic,
        strikethrough,
        heading,
        bulletList,
        numberedList,
        checklist,
        link,
        itemLink,
        onKeydown,
    };
}
