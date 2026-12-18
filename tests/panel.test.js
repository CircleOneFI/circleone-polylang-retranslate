/**
 * Renders the editor section with stand-ins for the WordPress packages and
 * checks what it shows and where: node tests/panel.test.js
 *
 * The stand-ins give the section a list of translations, the editor's state
 * and Polylang's Languages sidebar, and collect the buttons, the notice and
 * the links from what it renders.
 */

const assert = require( 'node:assert/strict' );
const path = require( 'node:path' );

const script = path.join( __dirname, '..', 'js', 'retranslate-panel.js' );

const POLYLANG = 'polylang-sidebar/polylang-sidebar';

const translations = [
	{ lang: 'en', name: 'English', post_id: 11, title: 'Beach', edit_url: 'https://example.test/wp/wp-admin/post.php?post=11&action=edit' },
	{ lang: 'uk', name: 'Українська', post_id: 12, title: '', edit_url: 'https://example.test/wp/wp-admin/post.php?post=12&action=edit' },
];

/**
 * @param {Object}      state
 * @param {boolean}     state.dirty The editor has unsaved changes.
 * @param {boolean}     state.saving The editor is saving.
 * @param {Array|null}  state.list The translations the server listed, null before it has answered.
 * @param {string}      state.sidebar The sidebar that is open in the editor.
 * @return {{hidden: boolean, where: string, buttons: string[], disabled: string[], notices: string[], links: string[], requests: string[]}} What the section shows and where it is.
 */
function render( { dirty = false, saving = false, list = translations, sidebar = POLYLANG } = {} ) {
	const requests = [];
	let panel;

	// What the page has: Polylang's sidebar with its own panel in it, when open.
	const polylangPanel = { name: "the end of Polylang's sidebar", children: [] };
	polylangPanel.appendChild = ( node ) => {
		node.parent = polylangPanel;
		polylangPanel.children.push( node );
	};
	global.document = {
		createElement: () => ( { className: '', parent: null, remove() {} } ),
		getElementById: ( id ) =>
			sidebar === POLYLANG && id === 'polylang-sidebar:polylang-sidebar'
				? { querySelector: ( selector ) => ( selector === '.components-panel' ? polylangPanel : null ) }
				: null,
	};

	// States live from one render to the next, in the order they are asked.
	const states = [];
	let asked = 0;
	let first = true;

	const component = ( name ) => Object.assign( () => null, { displayName: name } );
	const element = ( type, props, ...children ) => ( {
		type: typeof type === 'string' ? type : type.displayName,
		props: props || {},
		children: children.flat(),
	} );

	global.window = { circleOneRetranslate: { restNamespace: 'circleone-polylang-retranslate/v1' } };
	global.wp = {
		element: {
			createElement: element,
			// The first state of the section is the list of translations.
			useState: ( initial ) => {
				const index = asked++;
				if ( ! ( index in states ) ) {
					states[ index ] = index === 0 ? list : initial;
				}
				return [ states[ index ], ( value ) => ( states[ index ] = index === 0 ? list : value ) ];
			},
			// React runs these effects once: nothing they wait for changes here.
			useEffect: ( effect ) => ( first ? effect() : undefined ),
			createPortal: ( child, node ) => ( { type: 'Portal', props: { node }, children: [ child ] } ),
		},
		data: {
			useSelect: ( map ) =>
				map( ( store ) =>
					store === 'core/interface'
						? { getActiveComplementaryArea: ( scope ) => ( scope === 'core' ? sidebar : null ) }
						: {
								getCurrentPostId: () => 10,
								isEditedPostDirty: () => dirty,
								isSavingPost: () => saving,
						  }
				),
			useDispatch: () => ( {} ),
		},
		components: { Button: component( 'Button' ), Notice: component( 'Notice' ), Spinner: component( 'Spinner' ) },
		editor: { PluginDocumentSettingPanel: component( 'Panel' ) },
		apiFetch: ( options ) => {
			requests.push( options.path );
			return Promise.resolve( { translations: [] } );
		},
		i18n: { __: ( text ) => text, sprintf: ( text ) => text },
		plugins: {
			registerPlugin: ( name, settings ) => {
				panel = settings.render;
			},
		},
	};

	delete require.cache[ require.resolve( script ) ];
	require( script );

	const shown = { hidden: false, where: '', panels: 0, buttons: [], disabled: [], notices: [], links: [], requests };
	// The first render finds the place on the page, the second one fills it.
	panel();
	asked = 0;
	first = false;
	const tree = panel();
	if ( tree === null ) {
		shown.hidden = true;
		return shown;
	}
	( function collect( node ) {
		if ( ! node || typeof node !== 'object' ) {
			return;
		}
		const text = node.children.filter( ( child ) => typeof child === 'string' ).join( '' );
		if ( node.type === 'Button' ) {
			shown.buttons.push( text );
			if ( node.props.disabled ) {
				shown.disabled.push( text );
			}
		}
		if ( node.type === 'Portal' ) {
			shown.where = node.props.node.parent ? node.props.node.parent.name : 'nowhere on the page';
		}
		if ( node.type === 'Panel' ) {
			shown.panels++;
		}
		if ( node.type === 'Notice' ) {
			shown.notices.push( text );
		}
		if ( node.type === 'a' ) {
			shown.links.push( node.props.href );
		}
		node.children.forEach( collect );
	} )( tree );
	return shown;
}

const tests = {
	"the section is in Polylang's Languages sidebar, under Polylang's own content"() {
		const shown = render();

		assert.equal( shown.where, "the end of Polylang's sidebar" );
		assert.equal( shown.panels, 0, 'no panel of its own in the document settings' );
	},

	'nothing is shown while another sidebar is open'() {
		assert.equal( render( { sidebar: 'edit-post/document' } ).hidden, true );
	},

	'a saved page can be translated again, one language or all'() {
		const shown = render();

		assert.deepEqual( shown.buttons, [ 'Re-translate All', 'Re-translate', 'Re-translate' ] );
		assert.deepEqual( shown.disabled, [] );
		assert.deepEqual( shown.notices, [] );
	},

	'unsaved changes are saved first: the server translates the saved version'() {
		const shown = render( { dirty: true } );

		assert.deepEqual( shown.disabled, [ 'Re-translate All', 'Re-translate', 'Re-translate' ] );
		assert.deepEqual( shown.notices, [ 'Save your changes first. The translation is made from the saved version.' ] );
	},

	'the buttons wait while the page is being saved'() {
		const shown = render( { saving: true } );

		assert.equal( shown.disabled.length, 3 );
		assert.deepEqual( shown.notices, [] );
	},

	'the section is hidden until the page has translations'() {
		assert.equal( render( { list: null } ).hidden, true, 'before the server has answered' );
		assert.equal( render( { list: [] } ).hidden, true, 'a page without translations, or a translation' );
	},

	'the translations are asked from the plugin, not read from Polylang'() {
		assert.deepEqual( render().requests, [ '/circleone-polylang-retranslate/v1/translations?source_post_id=10' ] );
	},

	'the edit link is the one WordPress gives, also when WordPress is in a subfolder'() {
		assert.deepEqual( render().links, translations.map( ( translation ) => translation.edit_url ) );
	},
};

let failed = 0;
for ( const [ name, test ] of Object.entries( tests ) ) {
	try {
		test();
		console.log( `  ok   panel: ${ name }` );
	} catch ( error ) {
		failed++;
		console.log( `  FAIL panel: ${ name }\n       ${ error.message.split( '\n' ).join( '\n       ' ) }` );
	}
}
console.log( `\n${ Object.keys( tests ).length - failed } passed, ${ failed } failed` );
process.exit( failed > 0 ? 1 : 0 );
