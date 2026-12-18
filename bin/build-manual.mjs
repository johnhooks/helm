// Build a self-contained manual with the same chapter order as the Markdown index.
import { mkdir, readdir, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

const source = 'docs/user';
const output = 'build/manual';
const pages = new Map();
const index = 'README.md';

function filename(name) {
	return name === index ? 'index.html' : name.replace(/\.md$/, '.html');
}

for (const name of await readdir(source)) {
	if (!name.endsWith('.md')) {
		continue;
	}
	const markdown = await Bun.file(join(source, name)).text();
	const title = markdown.match(/^# (.+)$/m)?.[1];
	if (
		!title ||
		!/^(README|[a-z0-9-]+)\.md$/.test(name) ||
		name === 'index.md'
	) {
		throw new Error(`Invalid manual chapter or missing title: ${name}`);
	}
	const ids = new Set();
	const links = [];
	const html = Bun.markdown.html(markdown, {
		headings: { ids: true },
		noHtmlBlocks: true,
		noHtmlSpans: true,
	});
	const body = new HTMLRewriter()
		.on('[id]', {
			element(el) {
				ids.add(el.getAttribute('id'));
			},
		})
		.on('a[href]', {
			element(el) {
				const href = el.getAttribute('href');
				if (href.startsWith('https://')) {
					return;
				}
				const [target, fragment] = href.split('#');
				links.push({ target: target || name, fragment });
				if (target) {
					el.setAttribute(
						'href',
						filename(target) + (fragment ? '#' + fragment : '')
					);
				}
			},
		})
		.transform(html);
	pages.set(name, { title: Bun.escapeHTML(title), body, ids, links });
}

if (!pages.has(index)) {
	throw new Error(`Missing manual index: ${source}/${index}`);
}
const chapters = new Set(pages.get(index).links.map(({ target }) => target));
chapters.delete(index);
for (const [name, page] of pages) {
	if (name !== index && !chapters.has(name)) {
		throw new Error(`Add ${name} to the manual index`);
	}
	for (const { target, fragment } of page.links) {
		const linked = pages.get(target);
		if (!linked || (fragment && !linked.ids.has(fragment))) {
			throw new Error(
				`Broken link in ${name}: ${target}#${fragment ?? ''}`
			);
		}
	}
}

await mkdir(output, { recursive: true });
const tokens = await Bun.file(
	'resources/packages/ui/src/styles/tokens.css'
).text();
const styles = await Bun.file('resources/manual.css').text();
await writeFile(join(output, 'manual.css'), tokens + styles);

for (const [name, { title, body }] of pages) {
	const contents = [index, ...chapters]
		.map((chapter) => {
			const label =
				chapter === index ? 'All guides' : pages.get(chapter).title;
			const current = name === chapter ? ' aria-current="page"' : '';
			return `<a href="${filename(chapter)}"${current}>${label}</a>`;
		})
		.join('\n');
	const html = `<!doctype html>
<html lang="en" class="helm-page-root">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${title} · Helm</title>
<link rel="stylesheet" href="manual.css">
</head>
<body>
<header>
<a href="index.html">
<svg width="36" height="36" viewBox="0 0 40 40" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5">
<circle cx="20" cy="20" r="14" stroke-dasharray="30 5 48 5"/>
<ellipse cx="20" cy="20" rx="21" ry="5" transform="rotate(-36 20 20)"/>
<circle cx="20" cy="20" r="3" fill="currentColor"/>
</svg>
Helm <span>Pilot’s manual</span></a>
</header>
<main>
<article${name === index ? ' class="contents"' : ''}>${body}</article>
<nav aria-label="Pilot’s manual">${contents}</nav>
</main>
</body>
</html>\n`;
	await writeFile(join(output, filename(name)), html);
}
console.log(`Built ${pages.size} manual pages in ${output}`);
