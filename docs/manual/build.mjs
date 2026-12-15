/**
 * Builds the four GIAS user manuals (Word) from the screenshots in ./screenshots.
 *
 *   cd frontend && npm run manual:screenshots   # retake the screenshots (e2e demo data)
 *   cd docs/manual && npm install && npm run build
 *
 * The text lives in ./content.mjs; this file only lays it out.
 */
import { readFileSync, writeFileSync } from 'node:fs'
import {
  AlignmentType,
  BorderStyle,
  Document,
  Footer,
  Header,
  HeadingLevel,
  ImageRun,
  LevelFormat,
  Packer,
  PageBreak,
  PageNumber,
  Paragraph,
  ShadingType,
  TabStopType,
  TextRun,
} from 'docx'
import { MANUALS } from './content.mjs'

const GREEN = '006B2B'
const GOLD = 'C9A54E'
const INK = '1F2A24'
const MUTED = '5B6660'
const HEADING_FONT = 'Georgia'
const BODY_FONT = 'Calibri'

/** A4 with 1-inch margins: 6.27 in of text width, in pixels at 96 dpi. */
const CONTENT_WIDTH_PX = 600

const here = (file) => new URL(file, import.meta.url)

/** Width and height from a PNG's IHDR chunk. */
function pngSize(buffer) {
  return { width: buffer.readUInt32BE(16), height: buffer.readUInt32BE(20) }
}

/** "Choose **Save**" → runs, with **…** in bold. */
function runs(text, base = {}) {
  return text
    .split(/(\*\*[^*]+\*\*)/)
    .filter(Boolean)
    .map((part) =>
      part.startsWith('**')
        ? new TextRun({ ...base, text: part.slice(2, -2), bold: true })
        : new TextRun({ ...base, text: part }),
    )
}

function build(manual) {
  let figure = 0
  let list = 0
  let section = 0
  const children = []

  // Title page
  children.push(
    new Paragraph({ spacing: { before: 2400 }, children: [] }),
    new Paragraph({
      children: [
        new TextRun({
          text: 'GIAS',
          font: HEADING_FONT,
          size: 96,
          bold: true,
          color: GREEN,
        }),
      ],
    }),
    new Paragraph({
      spacing: { after: 480 },
      border: { bottom: { style: BorderStyle.SINGLE, size: 12, color: GOLD, space: 8 } },
      children: [
        new TextRun({
          text: 'GIS-Enabled Integrated Analytics System',
          font: BODY_FONT,
          size: 28,
          color: MUTED,
        }),
      ],
    }),
    new Paragraph({
      spacing: { after: 120 },
      children: [
        new TextRun({ text: 'User Manual', font: HEADING_FONT, size: 56, color: INK }),
      ],
    }),
    new Paragraph({
      spacing: { after: 960 },
      children: [
        new TextRun({ text: `for ${manual.audience}`, font: HEADING_FONT, size: 40, color: GREEN }),
      ],
    }),
    new Paragraph({
      children: [
        new TextRun({
          text: 'Davao del Norte State College · OJT & Linkages',
          font: BODY_FONT,
          size: 24,
          color: MUTED,
        }),
      ],
    }),
    new Paragraph({
      children: [new TextRun({ text: manual.edition, font: BODY_FONT, size: 24, color: MUTED })],
    }),
    new Paragraph({ children: [new PageBreak()] }),
  )

  // Contents (section titles; Word has no page numbers to offer without updating fields)
  children.push(
    new Paragraph({ heading: HeadingLevel.HEADING_1, children: [new TextRun('Contents')] }),
  )
  manual.blocks
    .filter((b) => b.h1)
    .forEach((b, i) =>
      children.push(
        new Paragraph({
          spacing: { after: 80 },
          children: [new TextRun({ text: `${i + 1}.  ${b.h1}`, size: 24 })],
        }),
      ),
    )
  children.push(new Paragraph({ children: [new PageBreak()] }))

  let sub = 0
  for (const block of manual.blocks) {
    if (block.h1) {
      section += 1
      sub = 0
      if (section > 1) children.push(new Paragraph({ children: [new PageBreak()] }))
      children.push(
        new Paragraph({
          heading: HeadingLevel.HEADING_1,
          children: [new TextRun(`${section}. ${block.h1}`)],
        }),
      )
    } else if (block.h2) {
      sub += 1
      children.push(
        new Paragraph({
          heading: HeadingLevel.HEADING_2,
          children: [new TextRun(`${section}.${sub} ${block.h2}`)],
        }),
      )
    } else if (block.p) {
      children.push(new Paragraph({ spacing: { after: 140 }, children: runs(block.p) }))
    } else if (block.steps || block.bullets) {
      list += 1
      const items = block.steps ?? block.bullets
      items.forEach((item) =>
        children.push(
          new Paragraph({
            numbering: { reference: block.steps ? 'steps' : 'bullets', level: 0, instance: list },
            spacing: { after: 80 },
            children: runs(item),
          }),
        ),
      )
      children.push(new Paragraph({ spacing: { after: 60 }, children: [] }))
    } else if (block.note) {
      children.push(
        new Paragraph({
          spacing: { before: 60, after: 200 },
          indent: { left: 200, right: 200 },
          shading: { type: ShadingType.CLEAR, color: 'auto', fill: 'FBF6E8' },
          border: { left: { style: BorderStyle.SINGLE, size: 24, color: GOLD, space: 8 } },
          children: [
            new TextRun({ text: `${block.label ?? 'Note'}: `, bold: true, color: '7A5C12' }),
            ...runs(block.note),
          ],
        }),
      )
    } else if (block.fig) {
      figure += 1
      const data = readFileSync(here(`screenshots/${block.fig}.png`))
      const { width, height } = pngSize(data)
      children.push(
        new Paragraph({
          alignment: AlignmentType.CENTER,
          keepNext: true,
          spacing: { before: 120, after: 60 },
          children: [
            new ImageRun({
              type: 'png',
              data,
              transformation: {
                width: CONTENT_WIDTH_PX,
                height: Math.round((CONTENT_WIDTH_PX * height) / width),
              },
              altText: { title: `Figure ${figure}`, description: block.caption, name: block.fig },
            }),
          ],
        }),
        new Paragraph({
          alignment: AlignmentType.CENTER,
          spacing: { after: 240 },
          children: [
            new TextRun({ text: `Figure ${figure}. `, bold: true, size: 18, color: MUTED }),
            new TextRun({ text: block.caption, italics: true, size: 18, color: MUTED }),
          ],
        }),
      )
    }
  }

  return new Document({
    creator: 'DNSC OJT & Linkages',
    title: `GIAS User Manual for ${manual.audience}`,
    description: `How ${manual.audience} use GIAS.`,
    styles: {
      default: {
        document: { run: { font: BODY_FONT, size: 22, color: INK } },
      },
      paragraphStyles: [
        {
          id: 'Heading1',
          name: 'Heading 1',
          basedOn: 'Normal',
          next: 'Normal',
          quickFormat: true,
          run: { font: HEADING_FONT, size: 36, bold: true, color: GREEN },
          paragraph: { spacing: { before: 240, after: 200 }, keepNext: true, outlineLevel: 0 },
        },
        {
          id: 'Heading2',
          name: 'Heading 2',
          basedOn: 'Normal',
          next: 'Normal',
          quickFormat: true,
          run: { font: HEADING_FONT, size: 28, bold: true, color: INK },
          paragraph: { spacing: { before: 320, after: 120 }, keepNext: true, outlineLevel: 1 },
        },
      ],
    },
    numbering: {
      config: [
        {
          reference: 'steps',
          levels: [
            {
              level: 0,
              format: LevelFormat.DECIMAL,
              text: '%1.',
              alignment: AlignmentType.LEFT,
              style: { paragraph: { indent: { left: 440, hanging: 300 } } },
            },
          ],
        },
        {
          reference: 'bullets',
          levels: [
            {
              level: 0,
              format: LevelFormat.BULLET,
              text: '•',
              alignment: AlignmentType.LEFT,
              style: { paragraph: { indent: { left: 440, hanging: 300 } } },
            },
          ],
        },
      ],
    },
    sections: [
      {
        properties: {
          page: { margin: { top: 1440, right: 1440, bottom: 1440, left: 1440 } },
          titlePage: true,
        },
        headers: {
          default: new Header({
            children: [
              new Paragraph({
                tabStops: [{ type: TabStopType.RIGHT, position: 9026 }],
                border: { bottom: { style: BorderStyle.SINGLE, size: 4, color: GOLD, space: 4 } },
                children: [
                  new TextRun({ text: 'GIAS User Manual', size: 18, color: GREEN, bold: true }),
                  new TextRun({ text: `\t${manual.audience}`, size: 18, color: MUTED }),
                ],
              }),
            ],
          }),
          first: new Header({ children: [new Paragraph({ children: [] })] }),
        },
        footers: {
          default: new Footer({
            children: [
              new Paragraph({
                alignment: AlignmentType.CENTER,
                children: [
                  new TextRun({ children: ['Page ', PageNumber.CURRENT], size: 18, color: MUTED }),
                ],
              }),
            ],
          }),
          first: new Footer({ children: [new Paragraph({ children: [] })] }),
        },
        children,
      },
    ],
  })
}

for (const manual of MANUALS) {
  const file = `GIAS User Manual - ${manual.audience}.docx`
  writeFileSync(here(file), await Packer.toBuffer(build(manual)))
  console.log(`wrote ${file}`)
}
