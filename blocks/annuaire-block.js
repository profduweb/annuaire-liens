const { registerBlockType } = wp.blocks;
const { InspectorControls } = wp.blockEditor;
const { PanelBody, ToggleControl, SelectControl, RangeControl, CheckboxControl, Placeholder } = wp.components;
const { __ } = wp.i18n;
const { useState, useEffect } = wp.element;

registerBlockType('annuaire-liens/display-block', {
	title: __('Annuaire de liens', 'annuaire-liens'),
	description: __('Affiche les liens de l\'annuaire avec options de filtrage et pagination.', 'annuaire-liens'),
	icon: 'admin-links',
	category: 'widgets',
	keywords: [
		__('liens', 'annuaire-liens'),
		__('annuaire', 'annuaire-liens'),
		__('directory', 'annuaire-liens'),
	],

	edit: function(props) {
		const { attributes, setAttributes } = props;
		const {
			categories = [],
			postsPerPage = 12,
			orderBy = 'title',
			displayStyle = 'simple',
			enablePagination = true,
			selectAllCategories = true,
		} = attributes;

		const [availableCategories, setAvailableCategories] = useState([]);
		const [loading, setLoading] = useState(true);

		// Fetch categories from AJAX
		useEffect(() => {
			const data = new FormData();
			data.append('action', 'annuaire_get_categories');
			data.append('nonce', (window.annuaireLiensBlock && window.annuaireLiensBlock.nonce) || '');

			fetch(wp.ajax.settings.url, { method: 'POST', body: data })
				.then(response => response.json())
				.then(result => {
					if (result.success && result.data) {
						setAvailableCategories(result.data);
					}
					setLoading(false);
				})
				.catch(error => {
					console.error('Error fetching categories:', error);
					setLoading(false);
				});
		}, []);

		// Handle "Select All" toggle
		const handleSelectAll = (value) => {
			setAttributes({ selectAllCategories: value });
			if (value) {
				setAttributes({ categories: [] });
			}
		};

		// Handle individual category toggle
		const handleCategoryToggle = (slug) => {
			let newCategories = [...categories];
			if (newCategories.includes(slug)) {
				newCategories = newCategories.filter(cat => cat !== slug);
			} else {
				newCategories.push(slug);
			}
			setAttributes({ categories: newCategories, selectAllCategories: false });
		};

		return wp.element.createElement(
			wp.element.Fragment,
			null,
			wp.element.createElement(
				InspectorControls,
				null,
				wp.element.createElement(
					PanelBody,
					{ title: __('Paramètres d\'affichage', 'annuaire-liens'), initialOpen: true },
					wp.element.createElement(SelectControl, {
						label: __('Style d\'affichage', 'annuaire-liens'),
						value: displayStyle,
						options: [
							{ label: __('Liste simple', 'annuaire-liens'), value: 'simple' },
							{ label: __('Liste avec description', 'annuaire-liens'), value: 'with-description' },
							{ label: __('Grille (cards)', 'annuaire-liens'), value: 'grid' },
						],
						onChange: (value) => setAttributes({ displayStyle: value }),
					}),
					wp.element.createElement(RangeControl, {
						label: __('Liens par page', 'annuaire-liens'),
						value: postsPerPage,
						onChange: (value) => setAttributes({ postsPerPage: value }),
						min: 1,
						max: 50,
						step: 1,
					}),
					wp.element.createElement(ToggleControl, {
						label: __('Afficher la pagination', 'annuaire-liens'),
						checked: enablePagination,
						onChange: (value) => setAttributes({ enablePagination: value }),
					}),
					wp.element.createElement(SelectControl, {
						label: __('Tri', 'annuaire-liens'),
						value: orderBy,
						options: [
							{ label: __('Alphabétique', 'annuaire-liens'), value: 'title' },
							{ label: __('Date (récent)', 'annuaire-liens'), value: 'date' },
							{ label: __('Aléatoire', 'annuaire-liens'), value: 'rand' },
						],
						onChange: (value) => setAttributes({ orderBy: value }),
					})
				),
				wp.element.createElement(
					PanelBody,
					{ title: __('Catégories', 'annuaire-liens'), initialOpen: true },
					wp.element.createElement(CheckboxControl, {
						label: wp.element.createElement('strong', null, __('Toutes les catégories', 'annuaire-liens')),
						checked: selectAllCategories,
						onChange: handleSelectAll,
					}),
					!selectAllCategories && (
						wp.element.createElement(
							'div',
							{ style: { marginTop: '1rem', paddingTop: '1rem', borderTop: '1px solid #ddd' } },
							loading
								? wp.element.createElement('p', null, __('Chargement des catégories...', 'annuaire-liens'))
								: availableCategories.length > 0
									? availableCategories.map((cat) =>
										wp.element.createElement(CheckboxControl, {
											key: cat.id,
											label: cat.name,
											checked: categories.includes(cat.slug),
											onChange: () => handleCategoryToggle(cat.slug),
										})
									)
									: wp.element.createElement('p', null, __('Aucune catégorie trouvée.', 'annuaire-liens'))
						)
					)
				)
			),
			wp.element.createElement(
				'div',
				{ className: 'wp-block-annuaire-liens-display-block' },
				wp.element.createElement(
					'div',
					{ style: { padding: '20px', background: '#f5f5f5', borderRadius: '4px', textAlign: 'center' } },
					wp.element.createElement('p', null, wp.element.createElement('strong', null, __('Annuaire de liens', 'annuaire-liens'))),
					wp.element.createElement('p', null,
						displayStyle === 'simple'
							? __('Affichage : Liste simple', 'annuaire-liens')
							: displayStyle === 'grid'
								? __('Affichage : Grille', 'annuaire-liens')
								: __('Affichage : Liste avec description', 'annuaire-liens')
					),
					wp.element.createElement('p', null, __('Liens par page : ', 'annuaire-liens') + postsPerPage),
					wp.element.createElement('p', null,
						selectAllCategories
							? __('Catégories : Toutes', 'annuaire-liens')
							: __('Catégories sélectionnées : ', 'annuaire-liens') + categories.length
					),
					wp.element.createElement('p', { style: { fontStyle: 'italic', color: '#666' } }, __('L\'aperçu sera affiché à la publication.', 'annuaire-liens'))
				)
			)
		);
	},

	save: function() {
		return null;
	},
});
