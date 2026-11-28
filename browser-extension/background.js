/**
 * Background Service Worker / Event Script for VTS Auto Editorial AI.
 * Opens the Side Panel on Chromium (Chrome / Edge) or toggles Sidebar / Tab on Firefox.
 */
( function () {
	'use strict';

	var api = typeof browser !== 'undefined' ? browser : chrome;

	// Chromium (Chrome & Edge): automatically open Side Panel when clicking the toolbar icon.
	if ( typeof chrome !== 'undefined' && chrome.sidePanel && chrome.sidePanel.setPanelBehavior ) {
		chrome.sidePanel.setPanelBehavior( { openPanelOnActionClick: true } ).catch( function () {
			// Ignore on browsers that manage side panel manually.
		} );
	}

	if ( api.action && api.action.onClicked ) {
		api.action.onClicked.addListener( function ( tab ) {
			// Firefox MV3: open sidebarAction if available.
			if ( typeof browser !== 'undefined' && browser.sidebarAction && browser.sidebarAction.open ) {
				browser.sidebarAction.open();
				return;
			}
			// Chromium fallback if setPanelBehavior was not triggered.
			if ( typeof chrome !== 'undefined' && chrome.sidePanel && chrome.sidePanel.open && tab && tab.windowId ) {
				chrome.sidePanel.open( { windowId: tab.windowId } );
				return;
			}
			// Universal fallback: open panel.html in a dedicated tab.
			api.tabs.create( { url: api.runtime.getURL( 'panel.html' ) } );
		} );
	}
} )();
