import React, { useEffect } from 'react';
import { __ } from '../i18n';

function getCloseIconUrl() {
  const base =
    (window.afmReact?.pluginUrl || window.afm_object?.plugin_url || '/wp-content/plugins/file-manager-advanced/') +
    'application/assets/images/shell/';
  return base + 'pro-popup-close.svg';
}

export default function ProTabShotLightbox({ src, alt, onClose }) {
  useEffect(() => {
    if (!src) {
      return undefined;
    }
    const onKeyDown = (event) => {
      if (event.key === 'Escape') {
        onClose();
      }
    };
    document.addEventListener('keydown', onKeyDown);
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    return () => {
      document.removeEventListener('keydown', onKeyDown);
      document.body.style.overflow = previousOverflow;
    };
  }, [src, onClose]);

  if (!src) {
    return null;
  }

  return (
    <div className="afm-pro-tab-lightbox" role="presentation" onClick={onClose}>
      <div
        className="afm-pro-tab-lightbox__panel"
        role="dialog"
        aria-modal="true"
        aria-label={alt || __( 'Screenshot preview', 'file-manager-advanced' )}
        onClick={(event) => event.stopPropagation()}
      >
        <button type="button" className="afm-pro-tab-lightbox__close" onClick={onClose} aria-label={__( 'Close', 'file-manager-advanced' )}>
          <img src={getCloseIconUrl()} alt="" width={28} height={28} />
        </button>
        <img className="afm-pro-tab-lightbox__image" src={src} alt={alt || ''} />
      </div>
    </div>
  );
}
