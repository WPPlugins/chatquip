/**
 * Custom webpack configuration for ChatQuip – AI Website Assistant.
 *
 * Extends the default `@wordpress/scripts` config with two entry points:
 * - admin:  React settings app (WordPress admin)
 * - widget: React chatbot widget (frontend)
 */
const path = require( 'path' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

module.exports = {
	...defaultConfig,
	entry: {
		admin: path.resolve( __dirname, 'src/admin/index.js' ),
		widget: path.resolve( __dirname, 'src/widget/index.js' ),
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( __dirname, 'assets/build' ),
		filename: '[name].js',
		clean: true,
	},
};
