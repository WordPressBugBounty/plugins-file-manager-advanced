import React, { useState } from 'react';
import { __, sprintf } from '../i18n';
import { PRO_TAB_UPSELL_CONTENT, getProTabShotUrl, getProTabShotFullUrl } from '../data/proTabUpsellContent';
import ProTabShotLightbox from './ProTabShotLightbox';

function getFeatureCheckAsset() {
  const base =
    (window.afmReact?.pluginUrl || window.afm_object?.plugin_url || '/wp-content/plugins/file-manager-advanced/') +
    'application/assets/images/pro-tabs/';
  return base + 'feature-check.svg';
}

function getArrowAsset() {
  const base =
    (window.afmReact?.pluginUrl || window.afm_object?.plugin_url || '/wp-content/plugins/file-manager-advanced/') +
    'application/assets/images/';
  return base + 'arrow.svg';
}

function buildPricingUrl(utmMedium) {
  const base =
    window.afmReact?.pricingUrl ||
    'https://advancedfilemanager.com/pricing/?utm_source=plugin&utm_medium=dashboard_card&utm_campaign=plugin';
  try {
    const url = new URL(base);
    url.searchParams.set('utm_medium', utmMedium);
    return url.toString();
  } catch (e) {
    return `https://advancedfilemanager.com/pricing/?utm_source=plugin&utm_medium=${encodeURIComponent(utmMedium)}&utm_campaign=plugin`;
  }
}

export default function ProTabUpsell({ tabKey }) {
  const content = PRO_TAB_UPSELL_CONTENT[tabKey];
  const [lightbox, setLightbox] = useState(null);

  if (!content) {
    return null;
  }

  const pricingUrl = buildPricingUrl(content.utmMedium);
  const shotsClass =
    content.shotsLayout === 'triple'
      ? 'afm-pro-tab-upsell__shots afm-pro-tab-upsell__shots--triple'
      : 'afm-pro-tab-upsell__shots';

  const openLightbox = (shot) => {
    setLightbox({
      src: getProTabShotFullUrl(shot.src),
      alt: shot.alt,
    });
  };

  return (
    <div className="afm-tab-panel afm-tab-panel--pro-upsell">
      <div className="afm-pro-tab-upsell">
        <div className="afm-pro-tab-upsell__card">
          <header className="afm-pro-tab-upsell__header">
            <h2 className="afm-pro-tab-upsell__title">{content.title}</h2>
            <p className="afm-pro-tab-upsell__desc">{content.description}</p>
          </header>

          <hr className="afm-pro-tab-upsell__divider" />

          <section className="afm-pro-tab-upsell__features">
            <h3 className="afm-pro-tab-upsell__features-title">{__( 'Key Features:', 'file-manager-advanced' )}</h3>
            <div className="afm-pro-tab-upsell__feature-grid">
              {content.features.map((row, rowIndex) => (
                <div key={rowIndex} className="afm-pro-tab-upsell__feature-row">
                  {row.map((label) => (
                    <div key={label} className="afm-pro-tab-upsell__feature">
                      <img src={getFeatureCheckAsset()} alt="" width={14} height={14} />
                      <span>{label}</span>
                    </div>
                  ))}
                </div>
              ))}
            </div>
          </section>

          <div className={shotsClass}>
            {content.shots.map((shot) => (
              <figure key={shot.caption} className="afm-pro-tab-upsell__shot">
                <button
                  type="button"
                  className="afm-pro-tab-upsell__shot-frame afm-pro-tab-upsell__shot-trigger"
                  onClick={() => openLightbox(shot)}
                  aria-label={sprintf(
                    /* translators: %s: screenshot description */
                    __( 'View full size: %s', 'file-manager-advanced' ),
                    shot.alt
                  )}
                >
                  <img
                    src={getProTabShotUrl(shot.src)}
                    alt={shot.alt}
                    width={300}
                    height={200}
                    loading="lazy"
                    decoding="async"
                  />
                </button>
                <figcaption>{shot.caption}</figcaption>
              </figure>
            ))}
          </div>

          <a
            href={pricingUrl}
            className="afm-pro-tab-upsell__cta"
            target="_blank"
            rel="noopener noreferrer"
          >
            <span>{__( 'Upgrade Now', 'file-manager-advanced' )}</span>
            <img src={getArrowAsset()} alt="" width={16} height={12} />
          </a>
        </div>
      </div>

      <ProTabShotLightbox
        src={lightbox?.src}
        alt={lightbox?.alt}
        onClose={() => setLightbox(null)}
      />
    </div>
  );
}
