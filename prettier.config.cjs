module.exports = {
	...require('@wordpress/prettier-config'),
	overrides: [
		{
			files: '*.md',
			options: { printWidth: 84, proseWrap: 'always' },
		},
	],
};
