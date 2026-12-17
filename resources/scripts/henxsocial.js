/**
 * HenXSocial Frontend Runtime
 * SPA / View-Transition safe: mounts idempotently via mw.hook('wikipage.content').
 */
( function () {
	'use strict';

	function createApi() {
		return new mw.Api( { parameters: { formatversion: 2 } } );
	}

	function esc( str ) {
		return String( str == null ? '' : str )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#39;' );
	}

	function extractApiError( code, data ) {
		if ( data && data.error && data.error.info ) {
			return data.error.info;
		}
		if ( typeof code === 'string' && code !== 'http' ) {
			return code;
		}
		return mw.msg( 'henxsocial-error-network' );
	}

	function showToast( text ) {
		var existing = document.querySelectorAll( '.henx-toast-popup.hxs-toast' );
		existing.forEach( function ( el ) {
			el.remove();
		} );
		var el = document.createElement( 'div' );
		el.className = 'henx-toast-popup hxs-toast';
		el.textContent = text;
		document.body.appendChild( el );
		requestAnimationFrame( function () {
			el.classList.add( 'show' );
		} );
		setTimeout( function () {
			el.classList.remove( 'show' );
			el.classList.add( 'is-leaving' );
			setTimeout( function () {
				el.remove();
			}, 280 );
		}, 2600 );
	}

	function closeModals() {
		document.querySelectorAll( '.hxs-modal-backdrop' ).forEach( function ( m ) {
			m.remove();
		} );
	}

	function syncAvatarDom( root, avatarData, isOwner ) {
		if ( !avatarData || !avatarData.url_l ) {
			return;
		}
		root.querySelectorAll( '[data-hxs-avatar]' ).forEach( function ( img ) {
			img.src = avatarData.url_l;
		} );
		// Instantly update HenXSkin topbar avatar without page reload (owner only)
		var topbarAvatar = document.querySelector( '#henx-userButton-avatar img' );
		if ( isOwner !== false && topbarAvatar && avatarData.url_m ) {
			topbarAvatar.src = avatarData.url_m;
		}
	}

	function isSafeHttpUrl( url ) {
		if ( typeof url !== 'string' || !url || /[\s\x00-\x1F\x7F<>"'`\\]/.test( url ) ) {
			return false;
		}
		try {
			var parsed = new URL( url );
			return ( parsed.protocol === 'http:' || parsed.protocol === 'https:' ) && !!parsed.hostname;
		} catch ( e ) {
			return false;
		}
	}

	function safeCssUrl( url ) {
		if ( typeof url !== 'string' || !url ) {
			return '';
		}
		var cleaned = url.replace( /[\x00-\x1F\x7F"'()\\]/g, '' ).trim();
		if ( isSafeHttpUrl( cleaned ) || /^\/(?!\/)[a-zA-Z0-9._/\-?=&%]+$/.test( cleaned ) ) {
			return cleaned;
		}
		return '';
	}

	function syncCoverDom( root, coverData ) {
		if ( !coverData ) {
			return;
		}
		root.querySelectorAll( '[data-hxs-cover]' ).forEach( function ( el ) {
			var safeUrl = safeCssUrl( coverData.cover_url || '' );
			if ( safeUrl ) {
				el.style.background = '';
				el.style.backgroundImage = "url('" + safeUrl + "')";
				el.style.backgroundSize = 'cover';
				el.style.backgroundPosition = 'center';
			} else if ( coverData.cover_style ) {
				el.setAttribute( 'style', coverData.cover_style );
			}
		} );
	}

	/* ==================== Interactive HTML5 Canvas Avatar Cropper ==================== */
	function openAvatarModal( root, cfg ) {
		closeModals();
		var backdrop = document.createElement( 'div' );
		backdrop.className = 'hxs-modal-backdrop';
		backdrop.innerHTML =
			'<div class="hxs-modal" role="dialog" aria-modal="true">' +
				'<div class="hxs-modal-head">' +
					'<h3 class="hxs-modal-title">' + esc( mw.msg( 'henxsocial-avatar-modal-title' ) ) + '</h3>' +
					'<button type="button" class="hxs-modal-close" data-hxs-close>&times;</button>' +
				'</div>' +
				'<div class="hxs-crop-stage">' +
					'<div class="hxs-crop-canvas-wrap"><canvas width="260" height="260"></canvas></div>' +
					'<div class="hxs-crop-controls">' +
						'<span>' + esc( mw.msg( 'henxsocial-avatar-zoom' ) ) + '</span>' +
						'<input type="range" min="1" max="3" step="0.02" value="1" data-hxs-zoom disabled>' +
					'</div>' +
					'<input type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="hxs-hidden" data-hxs-file>' +
					'<div style="display:flex;gap:10px;flex-wrap:wrap;justify-content:center;">' +
						'<button type="button" class="hxs-btn hxs-btn-ghost" data-hxs-pick>' + esc( mw.msg( 'henxsocial-avatar-choose' ) ) + '</button>' +
						( cfg.hasCustomAvatar ? '<button type="button" class="hxs-btn hxs-btn-danger" data-hxs-reset>' + esc( mw.msg( 'henxsocial-avatar-reset' ) ) + '</button>' : '' ) +
						'<button type="button" class="hxs-btn hxs-btn-primary" data-hxs-save disabled>' + esc( mw.msg( 'henxsocial-avatar-save' ) ) + '</button>' +
					'</div>' +
					'<div class="hxs-board-err hxs-hidden" data-hxs-modal-err style="width:100%;box-sizing:border-box;"></div>' +
				'</div>' +
			'</div>';

		document.body.appendChild( backdrop );

		var canvas = backdrop.querySelector( 'canvas' );
		var ctx = canvas.getContext( '2d' );
		var zoomInput = backdrop.querySelector( '[data-hxs-zoom]' );
		var fileInput = backdrop.querySelector( '[data-hxs-file]' );
		var saveBtn = backdrop.querySelector( '[data-hxs-save]' );
		var errBox = backdrop.querySelector( '[data-hxs-modal-err]' );

		var img = null;
		var canExport = false;
		var scale = 1;
		var minScale = 1;
		var offsetX = 0;
		var offsetY = 0;
		var dragging = false;
		var startX = 0;
		var startY = 0;

		function clampOffsets() {
			if ( !img ) {
				return;
			}
			var drawW = img.naturalWidth * minScale * scale;
			var drawH = img.naturalHeight * minScale * scale;
			var maxX = Math.max( 0, ( drawW - 260 ) / 2 );
			var maxY = Math.max( 0, ( drawH - 260 ) / 2 );
			offsetX = Math.max( -maxX, Math.min( maxX, offsetX ) );
			offsetY = Math.max( -maxY, Math.min( maxY, offsetY ) );
		}

		function redraw() {
			if ( !img ) {
				return;
			}
			ctx.clearRect( 0, 0, 260, 260 );
			clampOffsets();
			var drawW = img.naturalWidth * minScale * scale;
			var drawH = img.naturalHeight * minScale * scale;
			var dx = ( 260 - drawW ) / 2 + offsetX;
			var dy = ( 260 - drawH ) / 2 + offsetY;
			ctx.drawImage( img, dx, dy, drawW, drawH );
		}

		function mountImage( loaded, isFromLocalFile ) {
			var nw = loaded.naturalWidth || loaded.width || 260;
			var nh = loaded.naturalHeight || loaded.height || 260;
			img = loaded;
			minScale = Math.max( 260 / nw, 260 / nh );
			scale = 1;
			offsetX = 0;
			offsetY = 0;
			zoomInput.value = '1';
			zoomInput.disabled = false;
			canExport = isFromLocalFile;
			saveBtn.disabled = !isFromLocalFile;
			redraw();
		}

		// Load current avatar as initial interactive image (fixes blank-on-zoom bug!)
		if ( cfg.avatarUrlL ) {
			var initImg = new Image();
			if ( /^https?:\/\//i.test( cfg.avatarUrlL ) && cfg.avatarUrlL.indexOf( window.location.origin ) !== 0 ) {
				initImg.crossOrigin = 'anonymous';
			}
			initImg.onload = function () {
				if ( !img ) {
					mountImage( initImg, false );
					// If user already has a custom avatar, allow re-cropping & saving it
					if ( cfg.hasCustomAvatar ) {
						canExport = true;
					}
				}
			};
			initImg.src = cfg.avatarUrlL;
		}

		backdrop.querySelector( '[data-hxs-pick]' ).addEventListener( 'click', function () {
			fileInput.click();
		} );

		fileInput.addEventListener( 'change', function () {
			var file = fileInput.files && fileInput.files[0];
			if ( !file ) {
				return;
			}
			errBox.classList.add( 'hxs-hidden' );
			var reader = new FileReader();
			reader.onload = function ( ev ) {
				var loaded = new Image();
				loaded.onload = function () {
					mountImage( loaded, true );
				};
				loaded.src = ev.target.result;
			};
			reader.readAsDataURL( file );
		} );

		zoomInput.addEventListener( 'input', function () {
			if ( !img ) {
				return;
			}
			scale = parseFloat( zoomInput.value ) || 1;
			if ( canExport ) {
				saveBtn.disabled = false;
			}
			redraw();
		} );

		var wrap = backdrop.querySelector( '.hxs-crop-canvas-wrap' );
		wrap.addEventListener( 'pointerdown', function ( e ) {
			if ( !img ) {
				return;
			}
			dragging = true;
			startX = e.clientX - offsetX;
			startY = e.clientY - offsetY;
			wrap.setPointerCapture( e.pointerId );
		} );
		wrap.addEventListener( 'pointermove', function ( e ) {
			if ( !dragging ) {
				return;
			}
			offsetX = e.clientX - startX;
			offsetY = e.clientY - startY;
			if ( canExport ) {
				saveBtn.disabled = false;
			}
			redraw();
		} );
		wrap.addEventListener( 'pointerup', function () {
			dragging = false;
		} );

		saveBtn.addEventListener( 'click', function () {
			if ( !img || !canExport ) {
				return;
			}
			saveBtn.disabled = true;
			errBox.classList.add( 'hxs-hidden' );

			var outCanvas = document.createElement( 'canvas' );
			outCanvas.width = 512;
			outCanvas.height = 512;
			var octx = outCanvas.getContext( '2d' );
			octx.imageSmoothingEnabled = true;
			octx.imageSmoothingQuality = 'high';
			var ratio = 512 / 260;
			var drawW = ( img.naturalWidth || 260 ) * minScale * scale * ratio;
			var drawH = ( img.naturalHeight || 260 ) * minScale * scale * ratio;
			var dx = ( 512 - drawW ) / 2 + offsetX * ratio;
			var dy = ( 512 - drawH ) / 2 + offsetY * ratio;
			octx.drawImage( img, dx, dy, drawW, drawH );

			var dataUrl;
			try {
				dataUrl = outCanvas.toDataURL( 'image/png' );
				if ( dataUrl.length > 900000 ) {
					var avWebp = outCanvas.toDataURL( 'image/webp', 0.96 );
					if ( avWebp.startsWith( 'data:image/webp' ) ) {
						dataUrl = avWebp;
					}
				}
			} catch ( err ) {
				errBox.textContent = mw.msg( 'henxsocial-error-cors-image' );
				errBox.classList.remove( 'hxs-hidden' );
				saveBtn.disabled = false;
				return;
			}

			var api = createApi();
			api.postWithToken( 'csrf', {
				action: 'henxsocial-avatar',
				do: 'upload',
				userid: cfg.ownerId,
				image: dataUrl
			} ).done( function ( resp ) {
				var av = resp['henxsocial-avatar'] && resp['henxsocial-avatar'].avatar;
				if ( av ) {
					cfg.avatarUrlL = av.url_l;
					cfg.hasCustomAvatar = true;
					syncAvatarDom( root, av );
				}
				closeModals();
				showToast( mw.msg( 'henxsocial-avatar-saved' ) );
			} ).fail( function ( code, data ) {
				errBox.textContent = extractApiError( code, data );
				errBox.classList.remove( 'hxs-hidden' );
				saveBtn.disabled = false;
			} );
		} );

		var resetBtn = backdrop.querySelector( '[data-hxs-reset]' );
		if ( resetBtn ) {
			resetBtn.addEventListener( 'click', function () {
				if ( !window.confirm( mw.msg( 'henxsocial-avatar-confirm-remove' ) ) ) {
					return;
				}
				createApi().postWithToken( 'csrf', {
					action: 'henxsocial-avatar',
					do: 'remove',
					userid: cfg.ownerId
				} ).done( function ( resp ) {
					var av = resp['henxsocial-avatar'] && resp['henxsocial-avatar'].avatar;
					if ( av ) {
						cfg.avatarUrlL = av.url_l;
						cfg.hasCustomAvatar = false;
						syncAvatarDom( root, av );
					}
					closeModals();
					showToast( mw.msg( 'henxsocial-avatar-removed' ) );
				} );
			} );
		}

		backdrop.querySelector( '[data-hxs-close]' ).addEventListener( 'click', closeModals );
		backdrop.addEventListener( 'click', function ( e ) {
			if ( e.target === backdrop ) {
				closeModals();
			}
		} );
	}

	/* ==================== Interactive Wide Cover Banner Cropper & Preset Picker ==================== */
	function openCoverModal( root, cfg ) {
		closeModals();
		var CW = 480;
		var CH = 120;
		var presetsHtml = ( cfg.coverPresets || [] ).map( function ( pr ) {
			var active = ( !cfg.hasCustomCover && cfg.coverPreset === pr.key ) ? ' is-active' : '';
			return '<button type="button" class="hxs-cover-preset-btn' + active + '" data-hxs-pick-preset="' + esc( pr.key ) + '">' +
				'<span class="hxs-cover-swatch" style="background:' + esc( pr.css ) + ';"></span>' +
				'<span>' + esc( pr.label ) + '</span>' +
			'</button>';
		} ).join( '' );

		var backdrop = document.createElement( 'div' );
		backdrop.className = 'hxs-modal-backdrop';
		backdrop.innerHTML =
			'<div class="hxs-modal" role="dialog" aria-modal="true">' +
				'<div class="hxs-modal-head">' +
					'<h3 class="hxs-modal-title">' + esc( mw.msg( 'henxsocial-cover-modal-title' ) ) + '</h3>' +
					'<button type="button" class="hxs-modal-close" data-hxs-close>&times;</button>' +
				'</div>' +
				'<div class="hxs-crop-stage">' +
					'<div class="hxs-crop-cover-wrap"><canvas width="' + CW + '" height="' + CH + '"></canvas></div>' +
					'<div class="hxs-crop-controls">' +
						'<span>' + esc( mw.msg( 'henxsocial-avatar-zoom' ) ) + '</span>' +
						'<input type="range" min="1" max="3" step="0.02" value="1" data-hxs-cover-zoom disabled>' +
					'</div>' +
					'<input type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="hxs-hidden" data-hxs-cover-file>' +
					'<div style="display:flex;gap:10px;flex-wrap:wrap;justify-content:center;">' +
						'<button type="button" class="hxs-btn hxs-btn-ghost" data-hxs-cover-pick>' + esc( mw.msg( 'henxsocial-cover-choose' ) ) + '</button>' +
						'<button type="button" class="hxs-btn hxs-btn-primary" data-hxs-cover-save disabled>' + esc( mw.msg( 'henxsocial-cover-save' ) ) + '</button>' +
					'</div>' +
					'<div class="hxs-board-err hxs-hidden" data-hxs-modal-err style="width:100%;box-sizing:border-box;"></div>' +
					'<div class="hxs-cover-modal-presets">' +
						'<div class="hxs-muted" style="font-size:12.5px;margin-bottom:8px;">' + esc( mw.msg( 'henxsocial-cover-preset-hint' ) ) + '</div>' +
						'<div class="hxs-cover-grid">' + presetsHtml + '</div>' +
					'</div>' +
				'</div>' +
			'</div>';

		document.body.appendChild( backdrop );

		var canvas = backdrop.querySelector( 'canvas' );
		var ctx = canvas.getContext( '2d' );
		var zoomInput = backdrop.querySelector( '[data-hxs-cover-zoom]' );
		var fileInput = backdrop.querySelector( '[data-hxs-cover-file]' );
		var saveBtn = backdrop.querySelector( '[data-hxs-cover-save]' );
		var errBox = backdrop.querySelector( '[data-hxs-modal-err]' );

		var img = null;
		var scale = 1;
		var minScale = 1;
		var offsetX = 0;
		var offsetY = 0;
		var dragging = false;
		var startX = 0;
		var startY = 0;

		function clampOffsets() {
			if ( !img ) {
				return;
			}
			var drawW = img.naturalWidth * minScale * scale;
			var drawH = img.naturalHeight * minScale * scale;
			var maxX = Math.max( 0, ( drawW - CW ) / 2 );
			var maxY = Math.max( 0, ( drawH - CH ) / 2 );
			offsetX = Math.max( -maxX, Math.min( maxX, offsetX ) );
			offsetY = Math.max( -maxY, Math.min( maxY, offsetY ) );
		}

		function redraw() {
			if ( !img ) {
				return;
			}
			ctx.clearRect( 0, 0, CW, CH );
			clampOffsets();
			var drawW = img.naturalWidth * minScale * scale;
			var drawH = img.naturalHeight * minScale * scale;
			var dx = ( CW - drawW ) / 2 + offsetX;
			var dy = ( CH - drawH ) / 2 + offsetY;
			ctx.drawImage( img, dx, dy, drawW, drawH );
		}

		function mountCoverImg( loaded, enableSave ) {
			img = loaded;
			minScale = Math.max( CW / ( loaded.naturalWidth || CW ), CH / ( loaded.naturalHeight || CH ) );
			scale = 1;
			offsetX = 0;
			offsetY = 0;
			zoomInput.value = '1';
			zoomInput.disabled = false;
			saveBtn.disabled = !enableSave;
			redraw();
		}

		if ( cfg.hasCustomCover && cfg.coverUrl ) {
			var existing = new Image();
			existing.onload = function () {
				if ( !img ) {
					mountCoverImg( existing, false );
				}
			};
			existing.src = cfg.coverUrl;
		}

		backdrop.querySelector( '[data-hxs-cover-pick]' ).addEventListener( 'click', function () {
			fileInput.click();
		} );

		fileInput.addEventListener( 'change', function () {
			var file = fileInput.files && fileInput.files[0];
			if ( !file ) {
				return;
			}
			errBox.classList.add( 'hxs-hidden' );
			var reader = new FileReader();
			reader.onload = function ( ev ) {
				var loaded = new Image();
				loaded.onload = function () {
					mountCoverImg( loaded, true );
				};
				loaded.src = ev.target.result;
			};
			reader.readAsDataURL( file );
		} );

		zoomInput.addEventListener( 'input', function () {
			if ( !img ) {
				return;
			}
			scale = parseFloat( zoomInput.value ) || 1;
			saveBtn.disabled = false;
			redraw();
		} );

		var wrap = backdrop.querySelector( '.hxs-crop-cover-wrap' );
		wrap.addEventListener( 'pointerdown', function ( e ) {
			if ( !img ) {
				return;
			}
			dragging = true;
			startX = e.clientX - offsetX;
			startY = e.clientY - offsetY;
			wrap.setPointerCapture( e.pointerId );
		} );
		wrap.addEventListener( 'pointermove', function ( e ) {
			if ( !dragging ) {
				return;
			}
			offsetX = e.clientX - startX;
			offsetY = e.clientY - startY;
			saveBtn.disabled = false;
			redraw();
		} );
		wrap.addEventListener( 'pointerup', function () {
			dragging = false;
		} );

		saveBtn.addEventListener( 'click', function () {
			if ( !img ) {
				return;
			}
			saveBtn.disabled = true;
			errBox.classList.add( 'hxs-hidden' );

			// Adaptive 2K Retina cover export (up to 2400x600) preserving native source sharpness
			var srcCropW = Math.round( CW / ( minScale * scale ) );
			var outW = Math.min( 2400, Math.max( 1200, srcCropW ) );
			var outH = Math.round( outW / 4 );
			var outCanvas = document.createElement( 'canvas' );
			outCanvas.width = outW;
			outCanvas.height = outH;
			var octx = outCanvas.getContext( '2d' );
			octx.imageSmoothingEnabled = true;
			octx.imageSmoothingQuality = 'high';
			var ratio = outW / CW;
			var drawW = img.naturalWidth * minScale * scale * ratio;
			var drawH = img.naturalHeight * minScale * scale * ratio;
			var dx = ( outW - drawW ) / 2 + offsetX * ratio;
			var dy = ( outH - drawH ) / 2 + offsetY * ratio;
			octx.drawImage( img, dx, dy, drawW, drawH );

			// Prefer lossless PNG when compact to prevent double-lossy WebP compression
			var dataUrl = outCanvas.toDataURL( 'image/png' );
			if ( dataUrl.length > 1800000 ) {
				var cvWebp = outCanvas.toDataURL( 'image/webp', 0.97 );
				if ( cvWebp.startsWith( 'data:image/webp' ) ) {
					dataUrl = cvWebp;
				}
			}

			createApi().postWithToken( 'csrf', {
				action: 'henxsocial-avatar',
				do: 'uploadcover',
				userid: cfg.ownerId,
				image: dataUrl
			} ).done( function ( resp ) {
				var cv = resp['henxsocial-avatar'] && resp['henxsocial-avatar'].cover;
				if ( cv ) {
					cfg.hasCustomCover = true;
					cfg.coverUrl = cv.cover_url;
					cfg.coverPreset = cv.cover_preset;
					if ( cfg.profile ) {
						cfg.profile.cover_preset = cv.cover_preset;
					}
					syncCoverDom( root, cv );
				}
				closeModals();
				showToast( mw.msg( 'henxsocial-cover-saved' ) );
			} ).fail( function ( code, data ) {
				errBox.textContent = extractApiError( code, data );
				errBox.classList.remove( 'hxs-hidden' );
				saveBtn.disabled = false;
			} );
		} );

		backdrop.querySelectorAll( '[data-hxs-pick-preset]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var presetKey = btn.getAttribute( 'data-hxs-pick-preset' );
				btn.disabled = true;
				createApi().postWithToken( 'csrf', {
					action: 'henxsocial-avatar',
					do: 'removecover',
					userid: cfg.ownerId,
					preset: presetKey
				} ).done( function ( resp ) {
					var cv = resp['henxsocial-avatar'] && resp['henxsocial-avatar'].cover;
					if ( cv ) {
						cfg.hasCustomCover = false;
						cfg.coverUrl = '';
						cfg.coverPreset = cv.cover_preset;
						if ( cfg.profile ) {
							cfg.profile.cover_preset = cv.cover_preset;
						}
						syncCoverDom( root, cv );
					}
					closeModals();
					showToast( mw.msg( 'henxsocial-cover-preset-saved' ) );
				} ).fail( function ( code, data ) {
					errBox.textContent = extractApiError( code, data );
					errBox.classList.remove( 'hxs-hidden' );
					btn.disabled = false;
				} );
			} );
		} );

		backdrop.querySelector( '[data-hxs-close]' ).addEventListener( 'click', closeModals );
		backdrop.addEventListener( 'click', function ( e ) {
			if ( e.target === backdrop ) {
				closeModals();
			}
		} );
	}

	/* ==================== Inline Profile Edit Modal ==================== */
	function openProfileEditModal( root, cfg ) {
		closeModals();
		var p = cfg.profile || {};
		var existingLinks = normalizeClientLinks( p.links );
		if ( !existingLinks.length ) {
			existingLinks = [ { label: '', value: '' } ];
		}
		var linksRowsHtml = existingLinks.map( function ( lk ) {
			return buildLinkEditorRowHtml( lk.label, lk.value, 'link_label', 'link_value' );
		} ).join( '' );
		var safeCoverThumbUrl = safeCssUrl( cfg.coverUrl || '' );
		var presetsHtml = ( cfg.hasCustomCover && safeCoverThumbUrl
			? '<label class="hxs-cover-option"><input type="radio" name="cover_preset" value="__keep__" checked><span class="hxs-cover-swatch" style="background-image:url(\'' + esc( safeCoverThumbUrl ) + '\');background-size:cover;background-position:center;"></span><span>' + esc( mw.msg( 'henxsocial-cover-keep-custom' ) ) + '</span></label>'
			: ''
		) + ( cfg.coverPresets || [] ).map( function ( pr ) {
			var checked = ( !cfg.hasCustomCover && pr.key === p.cover_preset ) ? ' checked' : '';
			return '<label class="hxs-cover-option">' +
				'<input type="radio" name="cover_preset" value="' + esc( pr.key ) + '"' + checked + '>' +
				'<span class="hxs-cover-swatch" style="background:' + esc( pr.css ) + ';"></span>' +
				'<span>' + esc( pr.label ) + '</span>' +
			'</label>';
		} ).join( '' );

		var backdrop = document.createElement( 'div' );
		backdrop.className = 'hxs-modal-backdrop';
		backdrop.innerHTML =
			'<div class="hxs-modal" role="dialog" aria-modal="true">' +
				'<div class="hxs-modal-head">' +
					'<h3 class="hxs-modal-title">' + esc( mw.msg( 'henxsocial-profile-edit-title' ) ) + '</h3>' +
					'<button type="button" class="hxs-modal-close" data-hxs-close>&times;</button>' +
				'</div>' +
				'<form class="hxs-form" data-hxs-profile-form>' +
					'<div class="hxs-form-grid">' +
						'<label class="hxs-field"><span>' + esc( mw.msg( 'henxsocial-field-nickname' ) ) + '</span><input type="text" name="nickname" maxlength="40" value="' + esc( p.nickname || '' ) + '"></label>' +
						'<label class="hxs-field"><span>' + esc( mw.msg( 'henxsocial-field-title' ) ) + '</span><input type="text" name="title" maxlength="48" value="' + esc( p.title || '' ) + '"></label>' +
						'<label class="hxs-field"><span>' + esc( mw.msg( 'henxsocial-field-location' ) ) + '</span><input type="text" name="location" maxlength="60" value="' + esc( p.location || '' ) + '"></label>' +
					'</div>' +
					'<div class="hxs-field">' +
						'<span>' + esc( mw.msg( 'henxsocial-links-section-title' ) ) + '</span>' +
						'<div class="hxs-links-editor" data-hxs-links-editor data-hxs-max-links="12" data-hxs-name-label="link_label" data-hxs-name-value="link_value">' +
							'<div class="hxs-links-editor-list" data-hxs-links-list>' + linksRowsHtml + '</div>' +
							'<div class="hxs-links-editor-bar">' +
								'<button type="button" class="hxs-btn hxs-btn-sm hxs-btn-ghost" data-hxs-link-add>' + esc( mw.msg( 'henxsocial-links-add' ) ) + '</button>' +
								'<span class="hxs-muted" style="font-size:12px;">' + esc( mw.msg( 'henxsocial-links-hint' ) ) + '</span>' +
							'</div>' +
						'</div>' +
					'</div>' +
					'<label class="hxs-field"><span>' + esc( mw.msg( 'henxsocial-field-bio' ) ) + '</span><textarea name="bio" rows="5" maxlength="20000">' + esc( p.bio || '' ) + '</textarea></label>' +
					'<div class="hxs-field"><span>' + esc( mw.msg( 'henxsocial-field-cover' ) ) + '</span><div class="hxs-cover-grid">' + presetsHtml + '</div></div>' +
					'<label class="hxs-checkbox-row"><input type="checkbox" name="board_enabled"' + ( p.board_enabled !== false ? ' checked' : '' ) + '><span>' + esc( mw.msg( 'henxsocial-field-board-enabled' ) ) + '</span></label>' +
					'<div class="hxs-board-err hxs-hidden" data-hxs-modal-err></div>' +
					'<div class="hxs-form-actions">' +
						'<button type="button" class="hxs-btn hxs-btn-ghost" data-hxs-close>' + esc( mw.msg( 'henxsocial-cancel' ) ) + '</button>' +
						'<button type="submit" class="hxs-btn hxs-btn-primary" data-hxs-submit>' + esc( mw.msg( 'henxsocial-save' ) ) + '</button>' +
					'</div>' +
				'</form>' +
			'</div>';

		document.body.appendChild( backdrop );
		bindLinksEditor( backdrop.querySelector( '[data-hxs-links-editor]' ) );
		backdrop.querySelectorAll( '[data-hxs-close]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', closeModals );
		} );
		backdrop.addEventListener( 'click', function ( e ) {
			if ( e.target === backdrop ) {
				closeModals();
			}
		} );

		var form = backdrop.querySelector( '[data-hxs-profile-form]' );
		var errBox = backdrop.querySelector( '[data-hxs-modal-err]' );
		var submitBtn = backdrop.querySelector( '[data-hxs-submit]' );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			submitBtn.disabled = true;
			errBox.classList.add( 'hxs-hidden' );

			var fd = new FormData( form );
			var customLinks = collectLinksFromEditor( form.querySelector( '[data-hxs-links-editor]' ) );

			createApi().postWithToken( 'csrf', {
				action: 'henxsocial-profile',
				do: 'update',
				userid: cfg.ownerId,
				nickname: String( fd.get( 'nickname' ) || '' ),
				title: String( fd.get( 'title' ) || '' ),
				location: String( fd.get( 'location' ) || '' ),
				bio: String( fd.get( 'bio' ) || '' ),
				cover_preset: String( fd.get( 'cover_preset' ) || '__keep__' ),
				board_enabled: form.querySelector( '[name="board_enabled"]' ).checked ? 1 : 0,
				links: JSON.stringify( customLinks )
			} ).done( function ( resp ) {
				var payload = resp['henxsocial-profile'] || {};
				var updated = payload.profile;
				if ( updated ) {
					cfg.profile = updated;
					cfg.boardEnabled = !!updated.board_enabled;
					var newName = updated.nickname || cfg.ownerName;
					var nameEl = root.querySelector( '[data-hxs-bind="displayName"]' );
					if ( nameEl ) {
						nameEl.textContent = newName;
					}
					var titleEl = root.querySelector( '[data-hxs-bind="title"]' );
					if ( titleEl ) {
						titleEl.textContent = updated.title || '';
						titleEl.classList.toggle( 'hxs-hidden', !updated.title );
					}
					var bioEl = root.querySelector( '[data-hxs-bind="bio"]' );
					if ( bioEl ) {
						bioEl.innerHTML = payload.bio_html
							? payload.bio_html
							: '<span class="hxs-muted">' + esc( mw.msg( 'henxsocial-bio-empty' ) ) + '</span>';
					}
					var locEl = root.querySelector( '[data-hxs-bind="location"]' );
					if ( locEl ) {
						locEl.innerHTML = updated.location ? esc( updated.location ) : '<span class="hxs-muted">—</span>';
					}
					var linksBoxEl = root.querySelector( '[data-hxs-links-box]' );
					if ( linksBoxEl ) {
						linksBoxEl.innerHTML = renderLinksChipsHtml( updated.links );
					}
					var coverEl = root.querySelector( '[data-hxs-cover]' );
					var matchedPreset = ( cfg.coverPresets || [] ).find( function ( x ) {
						return x.key === updated.cover_preset;
					} );
					if ( coverEl && matchedPreset ) {
						cfg.hasCustomCover = false;
						cfg.coverUrl = '';
						cfg.coverPreset = updated.cover_preset;
						coverEl.style.backgroundImage = '';
						coverEl.style.background = matchedPreset.css;
					}
				}
				closeModals();
				showToast( mw.msg( 'henxsocial-profile-saved' ) );
			} ).fail( function ( code, data ) {
				errBox.textContent = extractApiError( code, data );
				errBox.classList.remove( 'hxs-hidden' );
				submitBtn.disabled = false;
			} );
		} );
	}

	/* ==================== Custom Links Editor Helpers ==================== */
	function normalizeClientLinks( raw ) {
		if ( !raw ) {
			return [];
		}
		if ( Array.isArray( raw ) ) {
			return raw.map( function ( item ) {
				return {
					label: String( ( item && item.label ) || '' ),
					value: String( ( item && ( item.value || item.url ) ) || '' )
				};
			} ).filter( function ( x ) {
				return x.value.trim() !== '';
			} );
		}
		var legacyMap = [
			[ 'website', mw.msg( 'henxsocial-field-link-website' ) ],
			[ 'bilibili', mw.msg( 'henxsocial-field-link-bilibili' ) ],
			[ 'github', mw.msg( 'henxsocial-field-link-github' ) ],
			[ 'qq', mw.msg( 'henxsocial-field-link-qq' ) ]
		];
		var out = [];
		legacyMap.forEach( function ( pair ) {
			var v = String( raw[pair[0]] || '' ).trim();
			if ( v ) {
				out.push( { label: pair[1], value: v } );
			}
		} );
		return out;
	}

	function buildLinkEditorRowHtml( label, value, labelName, valueName ) {
		return '<div class="hxs-link-edit-row" data-hxs-link-row>' +
			'<input type="text" name="' + esc( labelName ) + '" maxlength="24" value="' + esc( label || '' ) + '" placeholder="' + esc( mw.msg( 'henxsocial-links-label-placeholder' ) ) + '">' +
			'<input type="text" name="' + esc( valueName ) + '" maxlength="300" value="' + esc( value || '' ) + '" placeholder="' + esc( mw.msg( 'henxsocial-links-value-placeholder' ) ) + '">' +
			'<button type="button" class="hxs-btn hxs-btn-sm hxs-btn-ghost hxs-link-remove-btn" data-hxs-link-remove title="' + esc( mw.msg( 'henxsocial-links-remove' ) ) + '">&times;</button>' +
		'</div>';
	}

	function bindLinksEditor( editorEl ) {
		if ( !editorEl || editorEl.dataset.hxsLinksBound === '1' ) {
			return;
		}
		editorEl.dataset.hxsLinksBound = '1';
		var listEl = editorEl.querySelector( '[data-hxs-links-list]' );
		var addBtn = editorEl.querySelector( '[data-hxs-link-add]' );
		var maxLinks = parseInt( editorEl.getAttribute( 'data-hxs-max-links' ) || '12', 10 ) || 12;
		var labelName = editorEl.getAttribute( 'data-hxs-name-label' ) || 'link_label';
		var valueName = editorEl.getAttribute( 'data-hxs-name-value' ) || 'link_value';

		function syncAddState() {
			if ( !addBtn || !listEl ) {
				return;
			}
			var count = listEl.querySelectorAll( '[data-hxs-link-row]' ).length;
			addBtn.disabled = count >= maxLinks;
		}

		editorEl.addEventListener( 'click', function ( e ) {
			if ( !listEl ) {
				return;
			}
			var addTrigger = e.target && e.target.closest ? e.target.closest( '[data-hxs-link-add]' ) : null;
			if ( addTrigger && editorEl.contains( addTrigger ) ) {
				e.preventDefault();
				var rows = listEl.querySelectorAll( '[data-hxs-link-row]' );
				if ( rows.length >= maxLinks ) {
					showToast( mw.msg( 'henxsocial-links-max-reached' ) );
					return;
				}
				var temp = document.createElement( 'div' );
				temp.innerHTML = buildLinkEditorRowHtml( '', '', labelName, valueName );
				var newRow = temp.firstElementChild;
				listEl.appendChild( newRow );
				syncAddState();
				var firstInput = newRow.querySelector( 'input' );
				if ( firstInput ) {
					firstInput.focus();
				}
				return;
			}

			var removeTrigger = e.target && e.target.closest ? e.target.closest( '[data-hxs-link-remove]' ) : null;
			if ( removeTrigger && editorEl.contains( removeTrigger ) ) {
				e.preventDefault();
				var row = removeTrigger.closest( '[data-hxs-link-row]' );
				if ( !row ) {
					return;
				}
				var allRows = listEl.querySelectorAll( '[data-hxs-link-row]' );
				if ( allRows.length <= 1 ) {
					row.querySelectorAll( 'input' ).forEach( function ( inp ) {
						inp.value = '';
					} );
				} else {
					row.remove();
				}
				syncAddState();
			}
		} );

		syncAddState();
	}

	function collectLinksFromEditor( editorEl ) {
		if ( !editorEl ) {
			return [];
		}
		var out = [];
		editorEl.querySelectorAll( '[data-hxs-link-row]' ).forEach( function ( row ) {
			var inputs = row.querySelectorAll( 'input' );
			var label = inputs[0] ? String( inputs[0].value || '' ).trim() : '';
			var val = inputs[1] ? String( inputs[1].value || '' ).trim() : '';
			if ( val !== '' ) {
				out.push( { label: label, value: val } );
			}
		} );
		return out;
	}

	function renderLinksChipsHtml( links ) {
		var list = normalizeClientLinks( links );
		if ( !list.length ) {
			return '';
		}
		var items = list.map( function ( lk ) {
			if ( isSafeHttpUrl( lk.value ) ) {
				return '<a class="hxs-link-chip" href="' + esc( lk.value ) + '" target="_blank" rel="noopener noreferrer">' + esc( lk.label ) + ' ↗</a>';
			}
			return '<span class="hxs-link-chip hxs-link-static">' + esc( lk.label + ': ' + lk.value ) + '</span>';
		} );
		return '<div class="hxs-links-list">' + items.join( '' ) + '</div>';
	}

	function bindLevelsEditor( editorEl ) {
		if ( !editorEl || editorEl.dataset.hxsLevelsBound === '1' ) {
			return;
		}
		editorEl.dataset.hxsLevelsBound = '1';
		var listEl = editorEl.querySelector( '[data-hxs-levels-list]' );
		var addBtn = editorEl.querySelector( '[data-hxs-level-add]' );
		var maxRows = 50;

		function syncState() {
			if ( !addBtn || !listEl ) {
				return;
			}
			addBtn.disabled = listEl.querySelectorAll( '[data-hxs-level-row]' ).length >= maxRows;
		}

		editorEl.addEventListener( 'click', function ( e ) {
			if ( !listEl ) {
				return;
			}
			var addTrigger = e.target && e.target.closest ? e.target.closest( '[data-hxs-level-add]' ) : null;
			if ( addTrigger && editorEl.contains( addTrigger ) ) {
				e.preventDefault();
				if ( listEl.querySelectorAll( '[data-hxs-level-row]' ).length >= maxRows ) {
					return;
				}
				var temp = document.createElement( 'div' );
				temp.innerHTML = '<div class="hxs-link-edit-row" data-hxs-level-row>' +
					'<input type="number" name="level_min[]" min="1" max="999" value="" placeholder="' + esc( mw.msg( 'henxsocial-admin-level-min-placeholder' ) ) + '">' +
					'<input type="text" name="level_title[]" maxlength="32" value="" placeholder="' + esc( mw.msg( 'henxsocial-admin-level-title-placeholder' ) ) + '">' +
					'<button type="button" class="hxs-btn hxs-btn-sm hxs-btn-ghost hxs-link-remove-btn" data-hxs-level-remove title="' + esc( mw.msg( 'henxsocial-links-remove' ) ) + '">&times;</button>' +
				'</div>';
				var newRow = temp.firstElementChild;
				listEl.appendChild( newRow );
				syncState();
				var firstInp = newRow.querySelector( 'input' );
				if ( firstInp ) {
					firstInp.focus();
				}
				return;
			}
			var remTrigger = e.target && e.target.closest ? e.target.closest( '[data-hxs-level-remove]' ) : null;
			if ( remTrigger && editorEl.contains( remTrigger ) ) {
				e.preventDefault();
				var row = remTrigger.closest( '[data-hxs-level-row]' );
				if ( !row ) {
					return;
				}
				if ( listEl.querySelectorAll( '[data-hxs-level-row]' ).length <= 1 ) {
					row.querySelectorAll( 'input' ).forEach( function ( inp ) {
						inp.value = '';
					} );
				} else {
					row.remove();
				}
				syncState();
			}
		} );

		syncState();
	}

	/* ==================== Board Tab Controller ==================== */
	function createBoardController( root, cfg ) {
		var container = root.querySelector( '[data-hxs-board-root]' );
		var loaded = false;
		var offset = 0;
		var messages = [];
		var hasMore = false;

		function render() {
			var composerHtml = '';
			if ( !cfg.viewerLoggedIn ) {
				composerHtml = '<div class="hxs-board-composer"><p class="hxs-muted" style="margin:0;">' + esc( mw.msg( 'henxsocial-board-login-prompt' ) ) + '</p></div>';
			} else if ( !cfg.boardEnabled && !cfg.isOwner && !cfg.isMod ) {
				composerHtml = '<div class="hxs-board-composer"><p class="hxs-muted" style="margin:0;">' + esc( mw.msg( 'henxsocial-board-disabled-notice' ) ) + '</p></div>';
			} else if ( cfg.viewerMuted ) {
				composerHtml = '<div class="hxs-board-composer"><p class="hxs-muted" style="margin:0;">' + esc( mw.msg( 'henxsocial-board-muted-notice' ) ) + '</p></div>';
			} else {
				composerHtml =
					'<div class="hxs-board-composer">' +
						'<textarea class="hxs-board-textarea" data-hxs-board-input maxlength="' + ( cfg.boardMaxLength || 1000 ) + '" placeholder="' + esc( mw.msg( 'henxsocial-board-placeholder' ) ) + '"></textarea>' +
						'<div class="hxs-board-composer-bar">' +
							'<span class="hxs-muted" style="font-size:12px;">' + esc( mw.msg( 'henxsocial-board-hint' ) ) + '</span>' +
							'<button type="button" class="hxs-btn hxs-btn-primary" data-hxs-board-submit>' + esc( mw.msg( 'henxsocial-board-send' ) ) + '</button>' +
						'</div>' +
						'<div class="hxs-board-err hxs-hidden" data-hxs-board-err></div>' +
					'</div>';
			}

			var listHtml = '';
			if ( !messages.length ) {
				listHtml = '<p class="hxs-muted" style="text-align:center;padding:24px 0;">' + esc( mw.msg( 'henxsocial-board-empty' ) ) + '</p>';
			} else {
				listHtml = '<div class="hxs-board-list">' + messages.map( renderMessage ).join( '' ) + '</div>';
			}

			var moreHtml = hasMore
				? '<div style="text-align:center;margin-top:16px;"><button type="button" class="hxs-btn hxs-btn-ghost" data-hxs-board-more>' + esc( mw.msg( 'henxsocial-board-load-more' ) ) + '</button></div>'
				: '';

			container.innerHTML = composerHtml + listHtml + moreHtml;
			bindEvents();
		}

		function renderMessage( m ) {
			var pinTag = m.is_pinned ? '<span class="hxs-pill hxs-pill-level">' + esc( mw.msg( 'henxsocial-board-pinned' ) ) + '</span>' : '';
			var acts = [];
			if ( cfg.viewerLoggedIn && ( cfg.boardEnabled || cfg.isOwner || cfg.isMod ) && !cfg.viewerMuted ) {
				acts.push( '<button type="button" class="hxs-msg-act" data-hxs-reply="' + m.id + '" data-hxs-reply-user="' + m.author_id + '" data-hxs-reply-name="' + esc( m.author_display ) + '">' + esc( mw.msg( 'henxsocial-board-reply' ) ) + '</button>' );
			}
			if ( m.can_pin ) {
				acts.push( '<button type="button" class="hxs-msg-act" data-hxs-pin="' + m.id + '" data-hxs-pinned="' + ( m.is_pinned ? '1' : '0' ) + '">' + esc( mw.msg( m.is_pinned ? 'henxsocial-board-unpin' : 'henxsocial-board-pin' ) ) + '</button>' );
			}
			if ( m.can_delete ) {
				acts.push( '<button type="button" class="hxs-msg-act is-danger" data-hxs-del="' + m.id + '">' + esc( mw.msg( 'henxsocial-board-delete' ) ) + '</button>' );
			}
			if ( m.can_mute ) {
				acts.push( '<button type="button" class="hxs-msg-act is-danger" data-hxs-mute="' + m.author_id + '">' + esc( mw.msg( 'henxsocial-board-mute-user' ) ) + '</button>' );
			}

			var repliesHtml = '';
			if ( m.replies && m.replies.length ) {
				repliesHtml = '<div class="hxs-replies">' + m.replies.map( function ( r ) {
					var toHtml = r.reply_to_name ? '<span class="hxs-reply-to">@' + esc( r.reply_to_name ) + '</span>' : '';
					var rActs = [];
					if ( cfg.viewerLoggedIn && ( cfg.boardEnabled || cfg.isOwner || cfg.isMod ) && !cfg.viewerMuted ) {
						rActs.push( '<button type="button" class="hxs-msg-act" data-hxs-reply="' + m.id + '" data-hxs-reply-user="' + r.author_id + '" data-hxs-reply-name="' + esc( r.author_display ) + '">' + esc( mw.msg( 'henxsocial-board-reply' ) ) + '</button>' );
					}
					if ( r.can_delete ) {
						rActs.push( '<button type="button" class="hxs-msg-act is-danger" data-hxs-del="' + r.id + '">' + esc( mw.msg( 'henxsocial-board-delete' ) ) + '</button>' );
					}
					return '<div class="hxs-reply-item">' +
						'<a href="' + esc( r.author_url ) + '"><img class="hxs-avatar-xs" src="' + esc( r.author_avatar ) + '" alt="" loading="lazy"></a>' +
						'<div class="hxs-reply-main">' +
							'<div><a class="hxs-msg-author" href="' + esc( r.author_url ) + '">' + esc( r.author_display ) + '</a> <span class="hxs-msg-time">' + esc( r.created_at ) + '</span></div>' +
							'<div style="white-space:pre-wrap;word-break:break-word;margin-top:2px;">' + toHtml + esc( r.content ) + '</div>' +
							( rActs.length ? '<div style="display:flex;gap:12px;margin-top:4px;">' + rActs.join( '' ) + '</div>' : '' ) +
						'</div>' +
					'</div>';
				} ).join( '' ) + '</div>';
			}

			return '<article class="hxs-msg-card' + ( m.is_pinned ? ' is-pinned' : '' ) + '" data-hxs-msg="' + m.id + '">' +
				'<div class="hxs-msg-head">' +
					'<a href="' + esc( m.author_url ) + '"><img class="hxs-avatar-sm" src="' + esc( m.author_avatar ) + '" alt="" loading="lazy"></a>' +
					'<div>' +
						'<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">' +
							'<a class="hxs-msg-author" href="' + esc( m.author_url ) + '">' + esc( m.author_display ) + '</a>' +
							pinTag +
						'</div>' +
						'<div class="hxs-msg-time">' + esc( m.created_at ) + '</div>' +
					'</div>' +
				'</div>' +
				'<div class="hxs-msg-body">' + esc( m.content ) + '</div>' +
				( acts.length ? '<div class="hxs-msg-actions">' + acts.join( '' ) + '</div>' : '' ) +
				repliesHtml +
				'<div class="hxs-reply-slot" data-hxs-reply-slot="' + m.id + '"></div>' +
			'</article>';
		}

		function bindEvents() {
			var submitBtn = container.querySelector( '[data-hxs-board-submit]' );
			if ( submitBtn ) {
				submitBtn.addEventListener( 'click', function () {
					var ta = container.querySelector( '[data-hxs-board-input]' );
					var err = container.querySelector( '[data-hxs-board-err]' );
					var text = ( ta.value || '' ).trim();
					if ( !text ) {
						return;
					}
					submitBtn.disabled = true;
					err.classList.add( 'hxs-hidden' );
					createApi().postWithToken( 'csrf', {
						action: 'henxsocial-board',
						do: 'post',
						ownerid: cfg.ownerId,
						content: text
					} ).done( function () {
						showToast( mw.msg( 'henxsocial-board-posted' ) );
						reload();
					} ).fail( function ( code, data ) {
						err.textContent = extractApiError( code, data );
						err.classList.remove( 'hxs-hidden' );
						submitBtn.disabled = false;
					} );
				} );
			}

			container.querySelectorAll( '[data-hxs-reply]' ).forEach( function ( btn ) {
				btn.addEventListener( 'click', function () {
					var pid = parseInt( btn.getAttribute( 'data-hxs-reply' ), 10 );
					var replyUserId = parseInt( btn.getAttribute( 'data-hxs-reply-user' ), 10 );
					var replyName = btn.getAttribute( 'data-hxs-reply-name' ) || '';
					var slot = container.querySelector( '[data-hxs-reply-slot="' + pid + '"]' );
					if ( !slot ) {
						return;
					}
					slot.innerHTML =
						'<div class="hxs-reply-box">' +
							'<textarea class="hxs-board-textarea" style="min-height:60px;" placeholder="' + esc( mw.msg( 'henxsocial-board-reply-placeholder', replyName ) ) + '"></textarea>' +
							'<div style="display:flex;justify-content:flex-end;gap:8px;">' +
								'<button type="button" class="hxs-btn hxs-btn-sm hxs-btn-ghost" data-cancel-reply>' + esc( mw.msg( 'henxsocial-cancel' ) ) + '</button>' +
								'<button type="button" class="hxs-btn hxs-btn-sm hxs-btn-primary" data-send-reply>' + esc( mw.msg( 'henxsocial-board-reply' ) ) + '</button>' +
							'</div>' +
							'<div class="hxs-board-err hxs-hidden" data-reply-err></div>' +
						'</div>';
					var rTa = slot.querySelector( 'textarea' );
					var rErr = slot.querySelector( '[data-reply-err]' );
					var rSend = slot.querySelector( '[data-send-reply]' );
					rTa.focus();
					slot.querySelector( '[data-cancel-reply]' ).addEventListener( 'click', function () {
						slot.innerHTML = '';
					} );
					rSend.addEventListener( 'click', function () {
						var txt = ( rTa.value || '' ).trim();
						if ( !txt ) {
							return;
						}
						rSend.disabled = true;
						rErr.classList.add( 'hxs-hidden' );
						createApi().postWithToken( 'csrf', {
							action: 'henxsocial-board',
							do: 'post',
							ownerid: cfg.ownerId,
							parentid: pid,
							replytouserid: replyUserId,
							content: txt
						} ).done( function () {
							showToast( mw.msg( 'henxsocial-board-posted' ) );
							reload();
						} ).fail( function ( code, data ) {
							rErr.textContent = extractApiError( code, data );
							rErr.classList.remove( 'hxs-hidden' );
							rSend.disabled = false;
						} );
					} );
				} );
			} );

			container.querySelectorAll( '[data-hxs-del]' ).forEach( function ( btn ) {
				btn.addEventListener( 'click', function () {
					if ( !window.confirm( mw.msg( 'henxsocial-board-confirm-delete' ) ) ) {
						return;
					}
					createApi().postWithToken( 'csrf', {
						action: 'henxsocial-board',
						do: 'delete',
						messageid: parseInt( btn.getAttribute( 'data-hxs-del' ), 10 )
					} ).done( function () {
						showToast( mw.msg( 'henxsocial-board-deleted' ) );
						reload();
					} );
				} );
			} );

			container.querySelectorAll( '[data-hxs-pin]' ).forEach( function ( btn ) {
				btn.addEventListener( 'click', function () {
					var isPinned = btn.getAttribute( 'data-hxs-pinned' ) === '1';
					createApi().postWithToken( 'csrf', {
						action: 'henxsocial-board',
						do: isPinned ? 'unpin' : 'pin',
						messageid: parseInt( btn.getAttribute( 'data-hxs-pin' ), 10 )
					} ).done( function () {
						reload();
					} );
				} );
			} );

			container.querySelectorAll( '[data-hxs-mute]' ).forEach( function ( btn ) {
				btn.addEventListener( 'click', function () {
					createApi().postWithToken( 'csrf', {
						action: 'henxsocial-profile',
						do: 'mute',
						userid: cfg.ownerId,
						muteuserid: parseInt( btn.getAttribute( 'data-hxs-mute' ), 10 )
					} ).done( function () {
						showToast( mw.msg( 'henxsocial-board-muted-done' ) );
					} );
				} );
			} );

			var moreBtn = container.querySelector( '[data-hxs-board-more]' );
			if ( moreBtn ) {
				moreBtn.addEventListener( 'click', function () {
					moreBtn.disabled = true;
					fetchPage( true );
				} );
			}
		}

		function fetchPage( append ) {
			createApi().get( {
				action: 'henxsocial-board',
				do: 'list',
				ownerid: cfg.ownerId,
				limit: cfg.boardPageSize || 15,
				offset: append ? offset : 0
			} ).done( function ( resp ) {
				var payload = resp['henxsocial-board'] || {};
				var batch = payload.messages || [];
				messages = append ? messages.concat( batch ) : batch;
				offset = messages.length;
				hasMore = !!payload.has_more;
				loaded = true;
				var countBadge = root.querySelector( '[data-hxs-board-count]' );
				if ( countBadge && typeof payload.total === 'number' ) {
					countBadge.textContent = String( payload.total );
					countBadge.classList.toggle( 'hxs-hidden', payload.total === 0 );
				}
				render();
			} ).fail( function () {
				container.innerHTML = '<div class="hxs-board-err">' + esc( mw.msg( 'henxsocial-error-network' ) ) + '</div>';
			} );
		}

		function reload() {
			offset = 0;
			fetchPage( false );
		}

		return {
			ensureLoaded: function () {
				if ( !loaded ) {
					fetchPage( false );
				}
			}
		};
	}

	/* ==================== Achievements Tab Controller ==================== */
	function createAchievementsController( root, cfg ) {
		var container = root.querySelector( '[data-hxs-achievements-root]' );
		var loaded = false;
		var state = null;
		var filter = 'all';

		function render() {
			if ( !state ) {
				return;
			}
			var items = ( state.items || [] ).filter( function ( b ) {
				if ( filter === 'unlocked' ) {
					return b.unlocked;
				}
				if ( filter === 'locked' ) {
					return !b.unlocked;
				}
				return true;
			} );

			var toolbar =
				'<div class="hxs-ach-toolbar">' +
					'<div class="hxs-filter-pills">' +
						'<button type="button" class="hxs-filter-pill' + ( filter === 'all' ? ' is-active' : '' ) + '" data-hxs-filter="all">' + esc( mw.msg( 'henxsocial-badge-filter-all', state.total_count ) ) + '</button>' +
						'<button type="button" class="hxs-filter-pill' + ( filter === 'unlocked' ? ' is-active' : '' ) + '" data-hxs-filter="unlocked">' + esc( mw.msg( 'henxsocial-badge-filter-unlocked', state.unlocked_count ) ) + '</button>' +
						'<button type="button" class="hxs-filter-pill' + ( filter === 'locked' ? ' is-active' : '' ) + '" data-hxs-filter="locked">' + esc( mw.msg( 'henxsocial-badge-filter-locked', state.total_count - state.unlocked_count ) ) + '</button>' +
					'</div>' +
					( cfg.isOwner ? '<div style="display:flex;align-items:center;gap:10px;"><span class="hxs-muted" style="font-size:12px;">' + esc( mw.msg( 'henxsocial-badge-pin-hint', cfg.maxPinnedBadges ) ) + '</span><button type="button" class="hxs-btn hxs-btn-sm hxs-btn-ghost" data-hxs-sync>' + esc( mw.msg( 'henxsocial-badge-sync-btn' ) ) + '</button></div>' : '' ) +
				'</div>';

			var grid = '<div class="hxs-badge-grid">' + items.map( function ( b ) {
				var cls = 'hxs-badge-card hxs-rarity-' + esc( b.rarity ) + ( b.unlocked ? ' is-unlocked' : ' is-locked' ) + ( b.pinned ? ' is-pinned' : '' );
				var progBar = !b.unlocked && b.rule_type !== 'manual'
					? '<div class="hxs-exp-track" style="height:5px;"><div class="hxs-exp-fill" style="width:' + b.progress + '%;"></div></div>'
					: '';
				var footRight = b.unlocked
					? ( b.pinned ? '<span style="color:var(--hxs-accent);font-weight:700;">★ ' + esc( mw.msg( 'henxsocial-badge-pinned-tag' ) ) + '</span>' : '<span>' + esc( b.awarded_at ) + '</span>' )
					: '<span>' + ( b.rule_type === 'manual' ? esc( mw.msg( 'henxsocial-badge-manual' ) ) : b.current_value + ' / ' + b.rule_threshold ) + '</span>';

				return '<div class="' + cls + '" data-hxs-badge-code="' + esc( b.code ) + '" data-hxs-unlocked="' + ( b.unlocked ? '1' : '0' ) + '" style="' + ( cfg.isOwner && b.unlocked ? 'cursor:pointer;' : '' ) + '">' +
					'<div class="hxs-badge-top">' +
						'<div class="hxs-badge-icon-box">' + b.icon_html + '</div>' +
						'<div><div class="hxs-badge-name">' + esc( b.name ) + '</div><div class="hxs-badge-desc">' + esc( b.desc ) + '</div></div>' +
					'</div>' +
					progBar +
					'<div class="hxs-badge-foot"><span>' + esc( mw.msg( b.unlocked ? 'henxsocial-badge-unlocked' : 'henxsocial-badge-locked' ) ) + '</span>' + footRight + '</div>' +
				'</div>';
			} ).join( '' ) + '</div>';

			container.innerHTML = toolbar + grid;
			bind();
		}

		function syncHeaderPinned() {
			var row = root.querySelector( '[data-hxs-pinned-row]' );
			if ( !row || !state ) {
				return;
			}
			var byCode = {};
			( state.items || [] ).forEach( function ( b ) {
				byCode[b.code] = b;
			} );
			row.innerHTML = ( state.pinned_codes || [] ).map( function ( code ) {
				var b = byCode[code];
				if ( !b || !b.unlocked ) {
					return '';
				}
				return '<span class="hxs-pinned-chip hxs-rarity-' + esc( b.rarity ) + '" title="' + esc( b.name + ' — ' + b.desc ) + '">' + b.icon_html + '<span>' + esc( b.name ) + '</span></span>';
			} ).join( '' );
		}

		function bind() {
			container.querySelectorAll( '[data-hxs-filter]' ).forEach( function ( btn ) {
				btn.addEventListener( 'click', function () {
					filter = btn.getAttribute( 'data-hxs-filter' );
					render();
				} );
			} );

			var syncBtn = container.querySelector( '[data-hxs-sync]' );
			if ( syncBtn ) {
				syncBtn.addEventListener( 'click', function () {
					syncBtn.disabled = true;
					createApi().postWithToken( 'csrf', {
						action: 'henxsocial-achievements',
						do: 'sync',
						userid: cfg.ownerId
					} ).done( function ( resp ) {
						state = resp['henxsocial-achievements'];
						showToast( mw.msg( 'henxsocial-badge-synced' ) );
						render();
						syncHeaderPinned();
					} ).always( function () {
						syncBtn.disabled = false;
					} );
				} );
			}

			if ( cfg.isOwner ) {
				container.querySelectorAll( '[data-hxs-badge-code][data-hxs-unlocked="1"]' ).forEach( function ( card ) {
					card.addEventListener( 'click', function () {
						var code = card.getAttribute( 'data-hxs-badge-code' );
						var pinned = ( state.pinned_codes || [] ).slice();
						var idx = pinned.indexOf( code );
						if ( idx >= 0 ) {
							pinned.splice( idx, 1 );
						} else {
							if ( pinned.length >= cfg.maxPinnedBadges ) {
								showToast( mw.msg( 'henxsocial-badge-pin-limit', cfg.maxPinnedBadges ) );
								return;
							}
							pinned.push( code );
						}
						createApi().postWithToken( 'csrf', {
							action: 'henxsocial-profile',
							do: 'pinbadges',
							userid: cfg.ownerId,
							badges: JSON.stringify( pinned )
						} ).done( function ( resp ) {
							var saved = ( resp['henxsocial-profile'] && resp['henxsocial-profile'].pinned ) || pinned;
							state.pinned_codes = saved;
							( state.items || [] ).forEach( function ( b ) {
								b.pinned = saved.indexOf( b.code ) >= 0;
							} );
							showToast( mw.msg( idx >= 0 ? 'henxsocial-badge-unpinned' : 'henxsocial-badge-pinned' ) );
							render();
							syncHeaderPinned();
						} );
					} );
				} );
			}
		}

		function load() {
			createApi().get( {
				action: 'henxsocial-achievements',
				do: 'list',
				userid: cfg.ownerId
			} ).done( function ( resp ) {
				state = resp['henxsocial-achievements'];
				loaded = true;
				render();
			} ).fail( function () {
				container.innerHTML = '<div class="hxs-board-err">' + esc( mw.msg( 'henxsocial-error-network' ) ) + '</div>';
			} );
		}

		return {
			ensureLoaded: function () {
				if ( !loaded ) {
					load();
				}
			}
		};
	}

	/* ==================== Contributions & 365-Day Heatmap Controller ==================== */
	function createContributionsController( root, cfg ) {
		var container = root.querySelector( '[data-hxs-contributions-root]' );
		var loaded = false;

		function buildHeatmapHtml( map ) {
			var cells = [];
			var weeks = [];
			var today = new Date();
			today.setHours( 0, 0, 0, 0 );
			var start = new Date( today );
			start.setDate( start.getDate() - 364 - start.getDay() );

			var startKey = '';
			var endKey = '';
			var totalEditsYear = 0;
			var activeDaysYear = 0;
			var dayIndex = 0;

			for ( var d = new Date( start ); d <= today; d.setDate( d.getDate() + 1 ) ) {
				var yyyy = d.getFullYear();
				var monthNum = d.getMonth() + 1;
				var mm = String( monthNum ).padStart( 2, '0' );
				var dd = String( d.getDate() ).padStart( 2, '0' );
				var key = yyyy + '-' + mm + '-' + dd;
				if ( !startKey ) {
					startKey = key;
				}
				endKey = key;

				var weekIdx = Math.floor( dayIndex / 7 );
				if ( !weeks[weekIdx] ) {
					weeks[weekIdx] = { year: yyyy, month: monthNum };
				}

				var cnt = map[key] || 0;
				totalEditsYear += cnt;
				if ( cnt > 0 ) {
					activeDaysYear++;
				}
				var lv = cnt === 0 ? 0 : ( cnt <= 2 ? 1 : ( cnt <= 5 ? 2 : ( cnt <= 10 ? 3 : 4 ) ) );
				var tip = mw.msg( 'henxsocial-contrib-edits-on-day', key, cnt );
				cells.push( '<div class="hxs-hm-cell' + ( lv ? ' hxs-hm-l' + lv : '' ) + '" data-hxs-hm-tip="' + esc( tip ) + '" title="' + esc( tip ) + '"></div>' );
				dayIndex++;
			}

			var monthsHtml = '';
			var lastMonth = -1;
			var lastLabelCol = -10;
			for ( var w = 0; w < weeks.length; w++ ) {
				var info = weeks[w];
				var label = '';
				if ( info.month !== lastMonth ) {
					if ( w - lastLabelCol >= 3 ) {
						label = mw.msg( 'henxsocial-contrib-month-short', info.month );
						lastLabelCol = w;
					}
					lastMonth = info.month;
				}
				monthsHtml += '<span class="hxs-hm-month">' + esc( label ) + '</span>';
			}

			var weekdaysHtml =
				'<div class="hxs-hm-weekdays" aria-hidden="true">' +
					'<span></span><span>' + esc( mw.msg( 'henxsocial-contrib-weekday-mon' ) ) + '</span>' +
					'<span></span><span>' + esc( mw.msg( 'henxsocial-contrib-weekday-wed' ) ) + '</span>' +
					'<span></span><span>' + esc( mw.msg( 'henxsocial-contrib-weekday-fri' ) ) + '</span><span></span>' +
				'</div>';

			return '<div class="hxs-hm-status" data-hxs-hm-status>' + esc( mw.msg( 'henxsocial-contrib-heatmap-hint' ) ) + '</div>' +
				'<div class="hxs-heatmap-wrap">' +
					'<div class="hxs-hm-inner">' +
						'<div class="hxs-hm-months" style="grid-template-columns:repeat(' + weeks.length + ', 13px);">' + monthsHtml + '</div>' +
						'<div class="hxs-hm-body">' +
							weekdaysHtml +
							'<div class="hxs-heatmap-grid">' + cells.join( '' ) + '</div>' +
						'</div>' +
					'</div>' +
				'</div>' +
				'<div class="hxs-heatmap-footer">' +
					'<div class="hxs-heatmap-summary">' + esc( mw.msg( 'henxsocial-contrib-heatmap-summary', startKey, endKey, totalEditsYear, activeDaysYear ) ) + '</div>' +
					'<div class="hxs-heatmap-legend"><span>' + esc( mw.msg( 'henxsocial-contrib-less' ) ) + '</span>' +
						'<span class="hxs-hm-cell"></span>' +
						'<span class="hxs-hm-cell hxs-hm-l1"></span>' +
						'<span class="hxs-hm-cell hxs-hm-l2"></span>' +
						'<span class="hxs-hm-cell hxs-hm-l3"></span>' +
						'<span class="hxs-hm-cell hxs-hm-l4"></span>' +
					'<span>' + esc( mw.msg( 'henxsocial-contrib-more' ) ) + '</span></div>' +
				'</div>';
		}

		function load() {
			createApi().get( {
				action: 'henxsocial-contributions',
				do: 'user',
				userid: cfg.ownerId,
				limit: 25
			} ).done( function ( resp ) {
				var data = resp['henxsocial-contributions'] || {};
				var heatmapHtml = buildHeatmapHtml( data.heatmap || {} );
				var recent = data.recent || [];
				var newTag = esc( mw.msg( 'henxsocial-new-page-tag' ) );
				var diffLbl = esc( mw.msg( 'henxsocial-diff-label' ) );
				var recentHtml = !recent.length
					? '<p class="hxs-muted">' + esc( mw.msg( 'henxsocial-contrib-no-edits' ) ) + '</p>'
					: '<ul class="hxs-edit-list">' + recent.map( function ( e ) {
						var badge = e.is_new ? '<span class="hxs-tag-new">' + newTag + '</span>' : '';
						var cmt = e.comment ? '<span class="hxs-edit-comment">' + esc( e.comment ) + '</span>' : '';
						return '<li class="hxs-edit-row">' +
							'<div class="hxs-edit-main">' + badge + '<a class="hxs-edit-title" href="' + esc( e.url ) + '">' + esc( e.title ) + '</a>' + cmt + '</div>' +
							'<div class="hxs-edit-meta"><a href="' + esc( e.diff_url ) + '">' + diffLbl + '</a><span>' + esc( e.timestamp ) + '</span></div>' +
						'</li>';
					} ).join( '' ) + '</ul>';

				container.innerHTML =
					'<div class="hxs-card-head"><h3 class="hxs-card-title">' + esc( mw.msg( 'henxsocial-contrib-heatmap-title' ) ) + '</h3></div>' +
					heatmapHtml +
					'<h3 class="hxs-card-title" style="margin-top:24px !important;">' + esc( mw.msg( 'henxsocial-contrib-recent-title' ) ) + '</h3>' +
					recentHtml;

				// Instant hover/tap date readout
				var statusEl = container.querySelector( '[data-hxs-hm-status]' );
				var gridEl = container.querySelector( '.hxs-heatmap-grid' );
				if ( statusEl && gridEl ) {
					var updateTip = function ( e ) {
						var cell = e.target && e.target.closest ? e.target.closest( '[data-hxs-hm-tip]' ) : null;
						if ( cell ) {
							statusEl.textContent = cell.getAttribute( 'data-hxs-hm-tip' );
							statusEl.classList.add( 'is-active' );
						}
					};
					gridEl.addEventListener( 'mouseover', updateTip );
					gridEl.addEventListener( 'click', updateTip );
				}
				loaded = true;
			} ).fail( function () {
				container.innerHTML = '<div class="hxs-board-err">' + esc( mw.msg( 'henxsocial-error-network' ) ) + '</div>';
			} );
		}

		return {
			ensureLoaded: function () {
				if ( !loaded ) {
					load();
				}
			}
		};
	}

	/* ==================== Main Mount Entry (SPA / View-Transitions Safe) ==================== */
	function mount( $content ) {
		var scope = ( $content && $content[0] ) || document;
		var root = scope.querySelector ? scope.querySelector( '#henx-social-root' ) : document.getElementById( 'henx-social-root' );
		if ( !root || root.dataset.hxsMounted === '1' ) {
			return;
		}
		root.dataset.hxsMounted = '1';

		var cfg = {};
		try {
			cfg = JSON.parse( root.getAttribute( 'data-hxs-config' ) || '{}' );
		} catch ( e ) {
			return;
		}

		// Wire any inline custom-links & admin level editors
		root.querySelectorAll( '[data-hxs-links-editor]' ).forEach( bindLinksEditor );
		root.querySelectorAll( '[data-hxs-levels-editor]' ).forEach( bindLevelsEditor );

		// Delegated action triggers (avatar cropper, cover cropper, inline profile edit)
		root.addEventListener( 'click', function ( e ) {
			var btn = e.target && e.target.closest ? e.target.closest( '[data-hxs-action]' ) : null;
			if ( !btn || !root.contains( btn ) ) {
				return;
			}
			var action = btn.getAttribute( 'data-hxs-action' );
			if ( action === 'open-avatar' ) {
				e.preventDefault();
				openAvatarModal( root, cfg );
			} else if ( action === 'open-cover' ) {
				e.preventDefault();
				openCoverModal( root, cfg );
			} else if ( action === 'open-profile-edit' ) {
				e.preventDefault();
				openProfileEditModal( root, cfg );
			}
		} );

		// Tabs & lazy panels (only present on User: profile page)
		var tabBtns = root.querySelectorAll( '[data-hxs-tab]' );
		if ( !tabBtns.length ) {
			return;
		}

		var boardCtrl = createBoardController( root, cfg );
		var achCtrl = createAchievementsController( root, cfg );
		var contribCtrl = createContributionsController( root, cfg );

		function activateTab( tabKey, pushUrl ) {
			tabBtns.forEach( function ( b ) {
				var active = b.getAttribute( 'data-hxs-tab' ) === tabKey;
				b.classList.toggle( 'is-active', active );
				b.setAttribute( 'aria-selected', active ? 'true' : 'false' );
			} );
			root.querySelectorAll( '[data-hxs-panel]' ).forEach( function ( p ) {
				p.classList.toggle( 'is-active', p.getAttribute( 'data-hxs-panel' ) === tabKey );
			} );

			if ( tabKey === 'board' ) {
				boardCtrl.ensureLoaded();
			} else if ( tabKey === 'achievements' ) {
				achCtrl.ensureLoaded();
			} else if ( tabKey === 'contributions' ) {
				contribCtrl.ensureLoaded();
			}

			if ( pushUrl && window.history && window.history.replaceState ) {
				var u = new URL( window.location.href );
				if ( tabKey === 'overview' ) {
					u.searchParams.delete( 'tab' );
				} else {
					u.searchParams.set( 'tab', tabKey );
				}
				window.history.replaceState( null, '', u.toString() );
			}
		}

		tabBtns.forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				activateTab( btn.getAttribute( 'data-hxs-tab' ), true );
			} );
		} );

		// Activate initial tab from query param
		activateTab( cfg.initialTab || 'overview', false );
	}

	mw.hook( 'wikipage.content' ).add( mount );
}() );
