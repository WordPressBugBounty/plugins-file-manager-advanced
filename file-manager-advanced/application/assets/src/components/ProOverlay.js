import React from 'react';
import { __ } from '../i18n';

/**
 * Free-plugin upsell overlay (Pro admin panels ship from the Pro plugin bundle).
 */
export default function ProOverlay({ children, shouldShow = false }) {
  if (!shouldShow) {
    return children;
  }

  const pricingUrl = window.afmReact?.pricingUrl || 'https://advancedfilemanager.com/pricing/';

  return (
    <div className="afm-pro-overlay-host" style={{ position: 'relative' }}>
      <div className="afm-pro-overlay-host__content" style={{ filter: 'blur(2px)', pointerEvents: 'none', userSelect: 'none' }}>
        {children}
      </div>
      <div
        className="afm-pro-overlay-host__cta"
        style={{
          position: 'absolute',
          inset: 0,
          display: 'flex',
          alignItems: 'center',
          justifyContent: 'center',
          background: 'rgba(255,255,255,0.65)',
        }}
      >
        <a className="button button-primary" href={pricingUrl} target="_blank" rel="noopener noreferrer">
          {__( 'Upgrade to Pro', 'file-manager-advanced' )}
        </a>
      </div>
    </div>
  );
}
