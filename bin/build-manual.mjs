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
		.on('h2', {
			element(el) {
				if (name === index) {
					el.setAttribute('class', 'helm-label');
				}
			},
		})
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
const shared = await Bun.file('resources/public.css').text();
await writeFile('build/public.css', shared);
const styles = await Bun.file('resources/manual.css').text();
await writeFile(join(output, 'manual.css'), tokens + shared + styles);

// A site build can link back to WordPress. The plugin ZIP works offline.
function sitePath(key) {
	const path = process.env[key];
	if (!path) {
		return null;
	}
	if (!/^\/(?![\\/])/.test(path)) {
		throw new Error(`${key} must be a root-relative path`);
	}
	return Bun.escapeHTML(path);
}

const home = sitePath('HELM_MANUAL_HOME');
const bridge = sitePath('HELM_MANUAL_BRIDGE');
for (const [name, { title, body }] of pages) {
	const contents = [...chapters]
		.map((chapter) => {
			const current = name === chapter ? ' aria-current="page"' : '';
			return `<a href="${filename(chapter)}"${current}>${
				pages.get(chapter).title
			}</a>`;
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
<body class="helm-public">
<nav class="helm-links" aria-label="Main">
<a class="helm-label helm-signature" href="${home ?? 'index.html'}">Helm</a>
${home && name !== index ? '<a href="index.html">Pilot’s manual</a>' : ''}
${
	bridge
		? `<a class="helm-bridge" href="${bridge}">Bridge <span aria-hidden="true">→</span></a>`
		: ''
}
</nav>
<main>
<article${name === index ? ' class="contents"' : ''}>${body}</article>
${
	name === index
		? ''
		: `<nav class="guides" aria-label="Pilot’s manual">
<a class="helm-label" href="index.html">All guides</a>
${contents}
</nav>`
}
</main>
</body>
</html>\n`;
	await writeFile(join(output, filename(name)), html);
}
console.log(`Built ${pages.size} manual pages in ${output}`);
