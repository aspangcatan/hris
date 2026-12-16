/*
 * Two-level outline typed in a textarea: one item per line, a leading tab makes
 * a sub-item. Lists with sub-items read "A. / 1."; flat lists keep bullets.
 * app/Services/OutlineList.php mirrors these rules for saving and printing.
 */
(function (root) {
    const MAX_LENGTH = 255; // database column, including the leading tab

    function toLetters(n) {
        let s = "";
        for (; n > 0; n = Math.floor((n - 1) / 26)) s = String.fromCharCode(65 + (n - 1) % 26) + s;
        return s;
    }

    /** Text to [{level, text}], skipping blank lines. The first item is always level 1. */
    function parse(text) {
        const items = [];
        String(text || "").split(/\r?\n/).forEach(line => {
            const value = line.trim();
            if (value) items.push({level: items.length && line[0] === "\t" ? 2 : 1, text: value});
        });
        return items;
    }

    function rows(items) {
        const outline = items.some(it => it.level === 2);
        let letter = 0, number = 0;
        return items.map(it => {
            let marker = "•";
            if (outline && it.level === 1) { marker = toLetters(++letter) + "."; number = 0; }
            else if (outline) marker = (++number) + ".";
            return {level: it.level, marker: marker, text: it.text};
        });
    }

    /** Detects a typed marker and returns {kind, order, rest}, or null. */
    function readMarker(value) {
        let m = value.match(/^(?:[•·▪◦●○■\uF0B7\uF0A7*–-]\s+|o\t\s*)(\S.*)$/);
        if (m) return {kind: /^[◦○o]/.test(value) ? "sub-bullet" : "bullet", order: 0, rest: m[1]};
        m = value.match(/^\(?([A-Za-z]|\d{1,2})[.)]\s+(\S.*)$/);
        if (!m) return null;
        if (/\d/.test(m[1])) return {kind: "digit", order: parseInt(m[1]), rest: m[2]};
        const upper = m[1] === m[1].toUpperCase();
        return {kind: upper ? "upper" : "lower", order: m[1].toUpperCase().charCodeAt(0) - 64, rest: m[2]};
    }

    /**
     * Removes typed or pasted markers (A. 1. •) and turns them into levels: the
     * first kind seen is the main level, any other kind is a sub-item. Letters and
     * numbers only count when in sequence, so names like "J. Cruz" are left alone.
     */
    function normalize(text) {
        let mainKind = null;
        const last = {};
        return String(text || "").split(/\r?\n/).map(line => {
            let sub = /^(\t| {3,})/.test(line);
            let value = line.trim();
            const marker = readMarker(value);
            if (marker && (!marker.order || marker.order === 1 || marker.order === last[marker.kind] + 1)) {
                last[marker.kind] = marker.order;
                if (!mainKind && !sub) mainKind = marker.kind;
                if (mainKind && marker.kind !== mainKind) sub = true;
                value = marker.rest;
            }
            return (sub ? "\t" : "") + value.replace(/\t+/g, " ");
        }).join("\n");
    }

    /** Stored descriptions back to editable text. */
    function toText(descriptions) {
        return descriptions.join("\n");
    }

    /** 1-based position of the first item that does not fit the column, or 0. */
    function firstTooLong(items) {
        return items.findIndex(it => Array.from(it.text).length + (it.level === 2 ? 1 : 0) > MAX_LENGTH) + 1;
    }

    /** Indents (or outdents) the lines touched by the selection. Returns false if nothing changed. */
    function shift(el, outdent) {
        const text = el.value;
        const selStart = el.selectionStart, selEnd = el.selectionEnd;
        const start = text.lastIndexOf("\n", selStart - 1) + 1;
        const lastChar = selEnd > selStart && text[selEnd - 1] === "\n" ? selEnd - 1 : selEnd;
        let end = text.indexOf("\n", lastChar);
        if (end === -1) end = text.length;

        const before = text.slice(start, end).split("\n");
        const after = before.map((line, i) => {
            if (outdent) return line.replace(/^\t/, "");
            const isFirstItem = start === 0 && i === 0;
            return isFirstItem || line[0] === "\t" ? line : "\t" + line;
        });
        if (after.join("\n") === before.join("\n")) return false;

        const firstDelta = after[0].length - before[0].length;
        const totalDelta = after.join("\n").length - before.join("\n").length;
        replaceRange(el, start, end, after.join("\n"));
        el.setSelectionRange(Math.max(start, selStart + firstDelta), Math.max(start, selEnd + totalDelta));
        return true;
    }

    /** Edits through execCommand so Ctrl+Z keeps working, with a plain fallback. */
    function replaceRange(el, start, end, value) {
        el.focus();
        el.setSelectionRange(start, end);
        const done = value === "" ? document.execCommand("delete") : document.execCommand("insertText", false, value);
        if (!done) {
            el.setRangeText(value, start, end, "end");
            el.dispatchEvent(new Event("input", {bubbles: true}));
        }
    }

    function normalizeField(el) {
        const value = normalize(el.value);
        if (value === el.value) return;
        const fromEnd = el.value.length - el.selectionEnd;
        el.value = value;
        const caret = Math.max(0, value.length - fromEnd);
        if (document.activeElement === el) el.setSelectionRange(caret, caret);
        el.dispatchEvent(new Event("input", {bubbles: true}));
    }

    /** Wires the keyboard, paste and preview behaviour of one textarea. */
    function attach(el, onChange) {
        el.addEventListener("input", () => onChange(rows(parse(el.value))));
        el.addEventListener("paste", () => setTimeout(() => normalizeField(el), 0));
        el.addEventListener("blur", () => normalizeField(el));
        el.addEventListener("keydown", e => {
            if (e.isComposing || e.ctrlKey || e.altKey || e.metaKey) return;
            if (e.key === "Tab") {
                // Nothing to indent: let Tab move to the next field as usual.
                if (shift(el, e.shiftKey)) e.preventDefault();
            } else if (e.key === "Enter" && !e.shiftKey) {
                const lineStart = el.value.lastIndexOf("\n", el.selectionStart - 1) + 1;
                if (el.value[lineStart] === "\t" && el.selectionStart > lineStart) {
                    e.preventDefault();
                    // Enter on an empty sub-item goes back to the main level, as in Word.
                    if (el.value.slice(lineStart).split("\n")[0].trim() === "") shift(el, true);
                    else replaceRange(el, el.selectionStart, el.selectionEnd, "\n\t");
                }
            }
        });
    }

    root.OutlineList = {parse, rows, normalize, toText, firstTooLong, shift, normalizeField, attach, MAX_LENGTH};
    if (typeof module !== "undefined" && module.exports) module.exports = root.OutlineList;
})(typeof window !== "undefined" ? window : globalThis);
