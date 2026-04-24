/**
 * Annuaire de liens - Grouped Display Interactivity
 * Handles accordion, tabs, folders, and collapse functionality
 */

(function() {
	'use strict';

	// Initialize on document ready
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}

	function init() {
		initAccordion();
		initTabs();
		initCollapse();
	}

	/**
	 * Initialize accordion functionality
	 */
	function initAccordion() {
		const accordions = document.querySelectorAll('.al-accordion');

		accordions.forEach(function(accordion) {
			const headers = accordion.querySelectorAll('.al-accordion-header');

			headers.forEach(function(header) {
				header.addEventListener('click', function(e) {
					e.preventDefault();
					toggleAccordion(this);
				});

				// Keyboard support
				header.addEventListener('keydown', function(e) {
					if (e.key === 'Enter' || e.key === ' ') {
						e.preventDefault();
						toggleAccordion(this);
					}
				});
			});
		});
	}

	/**
	 * Toggle accordion item open/closed
	 */
	function toggleAccordion(header) {
		const item = header.closest('.al-accordion-item');
		const content = item.querySelector('.al-accordion-content');
		const isOpen = item.classList.contains('active');

		if (isOpen) {
			// Close
			item.classList.remove('active');
			content.style.display = 'none';
			header.setAttribute('aria-expanded', 'false');
		} else {
			// Open
			item.classList.add('active');
			content.style.display = 'block';
			header.setAttribute('aria-expanded', 'true');
		}
	}

	/**
	 * Initialize tab functionality
	 */
	function initTabs() {
		const tabGroups = document.querySelectorAll('.al-tabs');

		tabGroups.forEach(function(tabGroup) {
			const buttons = tabGroup.querySelectorAll('.al-tab-button');
			const panes = tabGroup.querySelectorAll('.al-tab-pane');

			buttons.forEach(function(button, index) {
				button.addEventListener('click', function(e) {
					e.preventDefault();
					switchTab(button, buttons, panes);
				});

				// Keyboard support
				button.addEventListener('keydown', function(e) {
					let targetIndex = index;

					if (e.key === 'ArrowLeft') {
						e.preventDefault();
						targetIndex = index === 0 ? buttons.length - 1 : index - 1;
					} else if (e.key === 'ArrowRight') {
						e.preventDefault();
						targetIndex = index === buttons.length - 1 ? 0 : index + 1;
					} else if (e.key === 'Home') {
						e.preventDefault();
						targetIndex = 0;
					} else if (e.key === 'End') {
						e.preventDefault();
						targetIndex = buttons.length - 1;
					}

					if (targetIndex !== index) {
						buttons[targetIndex].focus();
						switchTab(buttons[targetIndex], buttons, panes);
					}
				});
			});
		});
	}

	/**
	 * Switch active tab
	 */
	function switchTab(activeButton, allButtons, allPanes) {
		const tabValue = activeButton.getAttribute('data-tab');

		// Deactivate all buttons and panes
		allButtons.forEach(function(btn) {
			btn.classList.remove('active');
			btn.setAttribute('aria-selected', 'false');
		});

		allPanes.forEach(function(pane) {
			pane.classList.remove('active');
		});

		// Activate selected button and pane
		activeButton.classList.add('active');
		activeButton.setAttribute('aria-selected', 'true');

		const activePane = document.querySelector('[data-tab="' + tabValue + '"].al-tab-pane');
		if (activePane) {
			activePane.classList.add('active');
		}
	}

	/**
	 * Initialize collapse functionality (checkbox-based)
	 */
	function initCollapse() {
		const collapseInputs = document.querySelectorAll('.al-collapse-input');

		collapseInputs.forEach(function(input) {
			// Set initial ARIA attributes
			input.setAttribute('role', 'switch');
			input.setAttribute('aria-checked', input.checked);

			input.addEventListener('change', function() {
				// Update ARIA attribute
				this.setAttribute('aria-checked', this.checked);

				// Optional: Announce state change to screen readers
				const label = this.nextElementSibling;
				if (label) {
					const state = this.checked ? 'expanded' : 'collapsed';
					label.setAttribute('aria-expanded', this.checked ? 'true' : 'false');
				}
			});

			// Keyboard support for better accessibility
			input.addEventListener('keydown', function(e) {
				if (e.key === 'Enter' || e.key === ' ') {
					e.preventDefault();
					this.checked = !this.checked;
					// Trigger change event
					const event = new Event('change', { bubbles: true });
					this.dispatchEvent(event);
				}
			});
		});
	}

	// Export for testing if needed
	window.AL_Grouped = {
		init: init,
		initAccordion: initAccordion,
		initTabs: initTabs,
		initCollapse: initCollapse
	};
})();
