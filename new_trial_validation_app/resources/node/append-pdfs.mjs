// Appends PDF attachments behind a generated PDF form, page by page and at
// their original size (drawings are often printed 1:1). Called by
// App\Services\Pdf\NodePdfAppender with a JSON manifest on stdin:
//   { "form": path, "output": path, "attachments": [{ "path", "title", "notice": [lines] }] }
// An attachment that can't be read never stops the print: it gets a one-page
// notice instead. Prints { "failed": [index, ...] } on stdout.
import { readFile, writeFile } from 'node:fs/promises';
import process from 'node:process';
import { text } from 'node:stream/consumers';
import { PDFDocument, StandardFonts } from '@cantoo/pdf-lib';

const manifest = JSON.parse(await text(process.stdin));
const form = await PDFDocument.load(await readFile(manifest.form));
const failed = [];

// The built-in fonts only know Latin characters.
const printable = (value) =>
    String(value).replace(/[^\x20-\x7e\xa1-\xff]/g, '?');

const wrap = (value, font, size, width) => {
    const lines = [];
    let line = '';

    for (const char of printable(value)) {
        if (font.widthOfTextAtSize(line + char, size) > width) {
            const space = line.lastIndexOf(' ');
            const cut = space > 0 ? space + 1 : line.length;
            lines.push(line.slice(0, cut).trimEnd());
            line = line.slice(cut);
        }

        line += char;
    }

    return [...lines, line];
};

const addNotice = async ({ title, notice }) => {
    const bold = await form.embedFont(StandardFonts.HelveticaBold);
    const regular = await form.embedFont(StandardFonts.Helvetica);
    const page = form.addPage([595.28, 841.89]);
    let y = 760;

    for (const [value, font, size] of [
        [title, bold, 14],
        ...notice.map((line) => [line, regular, 11]),
    ]) {
        for (const line of wrap(value, font, size, 495)) {
            page.drawText(line, { x: 50, y, size, font });
            y -= size * 1.5;
        }

        y -= 6;
    }
};

for (const [index, attachment] of manifest.attachments.entries()) {
    try {
        // An empty password opens files that are only protected against editing.
        const source = await PDFDocument.load(await readFile(attachment.path), {
            password: '',
        });
        const pages = await form.copyPages(source, source.getPageIndices());

        if (pages.length === 0) {
            throw new Error('no pages');
        }

        pages.forEach((page) => form.addPage(page));
    } catch (error) {
        failed.push(index);
        console.error(`attachment ${index}: ${error?.message ?? error}`);
        await addNotice(attachment);
    }
}

await writeFile(manifest.output, await form.save());
process.stdout.write(JSON.stringify({ failed }));
