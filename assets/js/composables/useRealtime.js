/**
 * Statute SEO - Real-time updates composable for Vue.
 *
 * Provides Server-Sent Events (SSE) connection management with automatic reconnection.
 */
import { ref, onMounted, onUnmounted } from 'vue';
import { message } from 'ant-design-vue';
import { __ } from './useI18n';
import { withQuery } from '@/js/cloud/urls';

/**
 * RealtimeConnection class for managing SSE connections.
 */
class RealtimeConnection {
	constructor() {
		this.eventSource = null;
		this.listeners = new Map();
		this.reconnectAttempts = 0;
		this.maxReconnectAttempts = 5;
		this.reconnectDelay = 1000;
		this.maxReconnectDelay = 30000; // Max 30 seconds between reconnects
		this.isConnected = false;
		this.isOnline = navigator.onLine !== false; // Default to true if not available
	}

	/**
	 * Connect to the SSE endpoint.
	 */
	connect() {
		if ( this.eventSource ) {
			return;
		}

		// Check if EventSource is supported
		if ( typeof EventSource === 'undefined' ) {
			console.warn( '[Statute SEO] Server-Sent Events not supported in this browser' );
			return;
		}

		// Don't connect if offline
		if ( ! this.isOnline ) {
			console.log( '[Statute SEO] Offline, will connect when back online' );
			return;
		}

		const config = window.statuteSeoConfig || {};
		const restUrl = config.restUrl || '';
		const nonce = config.nonce || '';

		// Validate required config
		if ( ! restUrl || ! nonce ) {
			console.error( '[Statute SEO] Missing required configuration for realtime connection' );
			return;
		}

		const url = withQuery( `${ restUrl }realtime`, { _wpnonce: nonce } );

		try {
			this.eventSource = new EventSource( url, {
				withCredentials: true,
			} );

			this.eventSource.onopen = () => {
				console.log( '[Statute SEO] Realtime connected' );
				this.reconnectAttempts = 0;
				this.isConnected = true;
			};

			this.eventSource.onerror = ( error ) => {
				console.error( '[Statute SEO] Realtime error:', error );

				if ( this.eventSource.readyState === EventSource.CLOSED ) {
					this.isConnected = false;
					this.reconnect();
				}
			};

			// Handle specific event types
			this.eventSource.addEventListener( 'bulk_progress', ( event ) => {
				try {
					const data = JSON.parse( event.data );
					this.emit( 'bulk_progress', data );
				} catch ( e ) {
					console.error( '[Statute SEO] Failed to parse bulk_progress event:', e );
				}
			} );

			this.eventSource.addEventListener( 'score_update', ( event ) => {
				try {
					const data = JSON.parse( event.data );
					this.emit( 'score_update', data );
				} catch ( e ) {
					console.error( '[Statute SEO] Failed to parse score_update event:', e );
				}
			} );

			this.eventSource.addEventListener( 'audit_complete', ( event ) => {
				try {
					const data = JSON.parse( event.data );
					this.emit( 'audit_complete', data );
				} catch ( e ) {
					console.error( '[Statute SEO] Failed to parse audit_complete event:', e );
				}
			} );

			this.eventSource.addEventListener( 'connected', ( event ) => {
				try {
					const data = JSON.parse( event.data );
					this.emit( 'connected', data );
				} catch ( e ) {
					// Ignore parse errors for connected event
				}
			} );

			this.eventSource.addEventListener( 'heartbeat', () => {
				// Heartbeat received, connection is alive
			} );
		} catch ( error ) {
			console.error( '[Statute SEO] Failed to create EventSource:', error );
			this.reconnect();
		}
	}

	/**
	 * Disconnect from the SSE endpoint.
	 */
	disconnect() {
		if ( this.eventSource ) {
			this.eventSource.close();
			this.eventSource = null;
		}
		this.isConnected = false;
	}

	/**
	 * Attempt to reconnect with exponential backoff.
	 */
	reconnect() {
		if ( this.reconnectAttempts >= this.maxReconnectAttempts ) {
			console.warn( '[Statute SEO] Max SSE reconnect attempts reached' );
			return;
		}

		// Don't reconnect if offline
		if ( ! this.isOnline ) {
			console.log( '[Statute SEO] Offline, will reconnect when back online' );
			return;
		}

		this.reconnectAttempts++;

		// Exponential backoff with cap
		const delay = Math.min(
			this.reconnectDelay * Math.pow( 2, this.reconnectAttempts - 1 ),
			this.maxReconnectDelay
		);

		console.log( `[Statute SEO] Reconnecting in ${ delay }ms (attempt ${ this.reconnectAttempts })` );

		setTimeout( () => {
			this.disconnect();
			this.connect();
		}, delay );
	}

	/**
	 * Set online status and reconnect if needed.
	 *
	 * @param {boolean} online - Online status
	 */
	setOnline( online ) {
		const wasOffline = ! this.isOnline;
		this.isOnline = online;

		if ( online && wasOffline ) {
			console.log( '[Statute SEO] Back online, reconnecting...' );
			this.reconnectAttempts = 0; // Reset attempts on online event
			this.connect();
		} else if ( ! online && this.eventSource ) {
			console.log( '[Statute SEO] Gone offline, pausing connection' );
			this.disconnect();
		}
	}

	/**
	 * Subscribe to an event type.
	 *
	 * @param {string}   eventType Event type to subscribe to
	 * @param {Function} callback  Callback function
	 * @return {Function} Unsubscribe function
	 */
	on( eventType, callback ) {
		if ( ! this.listeners.has( eventType ) ) {
			this.listeners.set( eventType, new Set() );
		}
		this.listeners.get( eventType ).add( callback );

		// Return unsubscribe function
		return () => {
			this.off( eventType, callback );
		};
	}

	/**
	 * Unsubscribe from an event type.
	 *
	 * @param {string}   eventType Event type
	 * @param {Function} callback  Callback function
	 */
	off( eventType, callback ) {
		if ( this.listeners.has( eventType ) ) {
			this.listeners.get( eventType ).delete( callback );
		}
	}

	/**
	 * Emit an event to all listeners.
	 *
	 * @param {string} eventType Event type
	 * @param {*}      data      Event data
	 */
	emit( eventType, data ) {
		if ( this.listeners.has( eventType ) ) {
			this.listeners.get( eventType ).forEach( ( callback ) => {
				try {
					callback( data );
				} catch ( error ) {
					console.error( `[Statute SEO] Error in ${ eventType } listener:`, error );
				}
			} );
		}
	}
}

// Singleton connection instance
let connection = null;

/**
 * Get or create the singleton connection.
 *
 * @return {RealtimeConnection} Connection instance
 */
function getConnection() {
	if ( ! connection ) {
		connection = new RealtimeConnection();
	}
	return connection;
}

/**
 * Vue composable for real-time SSE updates.
 *
 * @return {Object} Real-time connection utilities
 */
export function useRealtime() {
	const connected = ref( false );
	const error = ref( null );
	let unsubscribers = [];
	let onlineHandler = null;
	let offlineHandler = null;

	/**
	 * Connect to the SSE endpoint.
	 */
	const connect = () => {
		const conn = getConnection();
		conn.connect();
		connected.value = conn.isConnected;

		// Subscribe to connection state changes
		const unsubscribe = conn.on( 'connected', () => {
			connected.value = true;
		} );
		unsubscribers.push( unsubscribe );
	};

	/**
	 * Disconnect from the SSE endpoint.
	 */
	const disconnect = () => {
		const conn = getConnection();
		conn.disconnect();
		connected.value = false;
	};

	/**
	 * Subscribe to a specific event type.
	 *
	 * @param {string}   eventType Event type (bulk_progress, score_update, audit_complete)
	 * @param {Function} callback  Callback function
	 * @return {Function} Unsubscribe function
	 */
	const subscribe = ( eventType, callback ) => {
		const conn = getConnection();

		// Ensure connection is established
		if ( ! conn.isConnected ) {
			connect();
		}

		const unsubscribe = conn.on( eventType, callback );
		unsubscribers.push( unsubscribe );

		return unsubscribe;
	};

	/**
	 * Subscribe to bulk optimization progress.
	 *
	 * @param {Function} callback Callback function
	 * @return {Function} Unsubscribe function
	 */
	const subscribeBulkProgress = ( callback ) => {
		return subscribe( 'bulk_progress', callback );
	};

	/**
	 * Subscribe to SEO score updates.
	 *
	 * @param {Function} callback Callback function
	 * @return {Function} Unsubscribe function
	 */
	const subscribeScoreUpdate = ( callback ) => {
		return subscribe( 'score_update', callback );
	};

	// Setup online/offline listeners
	onMounted( () => {
		const conn = getConnection();

		onlineHandler = () => {
			conn.setOnline( true );
			connected.value = conn.isConnected;
		};

		offlineHandler = () => {
			conn.setOnline( false );
			connected.value = false;
		};

		window.addEventListener( 'online', onlineHandler );
		window.addEventListener( 'offline', offlineHandler );
	} );

	// Cleanup on unmount
	onUnmounted( () => {
		unsubscribers.forEach( ( unsubscribe ) => unsubscribe() );
		unsubscribers = [];

		if ( onlineHandler ) {
			window.removeEventListener( 'online', onlineHandler );
		}
		if ( offlineHandler ) {
			window.removeEventListener( 'offline', offlineHandler );
		}
	} );

	return {
		// State
		connected,
		error,

		// Actions
		connect,
		disconnect,
		subscribe,
		subscribeBulkProgress,
		subscribeScoreUpdate,
	};
}

export default useRealtime;
