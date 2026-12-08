import React, { Suspense, useEffect, useRef, useState } from 'react';
import { useHashNavigation } from '../hooks/useHashNavigation';
import { isFmOnlyAccess } from '../utils/access';
import { __ } from '../i18n';
import Icon from './Icon';
import AfmTabErrorBoundary from './AfmTabErrorBoundary';
import Dashboard from './Dashboard';
import SettingsPanel from './SettingsPanel';
import ProTabUpsell from './ProTabUpsell';

const FileManagerPanel = React.lazy(() => import('./FileManagerPanel'));
const DocumentationPanel = React.lazy(() => import('./DocumentationPanel'));

function ProAdminPanel({ panelKey }) {
  const [panelReady, setPanelReady] = useState(
    () => typeof window !== 'undefined' && Boolean(window.AFMProAdmin?.[panelKey])
  );

  useEffect(() => {
    if (typeof window === 'undefined') {
      return undefined;
    }
    if (window.AFMProAdmin?.[panelKey]) {
      setPanelReady(true);
      return undefined;
    }
    const onReady = () => {
      if (window.AFMProAdmin?.[panelKey]) {
        setPanelReady(true);
      }
    };
    window.addEventListener('afm-pro-admin-ready', onReady);
    return () => window.removeEventListener('afm-pro-admin-ready', onReady);
  }, [panelKey]);

  const Panel = panelReady && typeof window !== 'undefined' ? window.AFMProAdmin?.[panelKey] : null;
  if (!Panel) {
    return (
      <div className="afm-pro-panel-loading" style={{ padding: '32px', textAlign: 'center' }}>
        {__( 'Loading Pro features…', 'file-manager-advanced' )}
      </div>
    );
  }
  return <Panel />;
}

function getShellAssetUrl(filename) {
  const base = (window.afmReact?.pluginUrl || window.afm_object?.plugin_url || '/wp-content/plugins/file-manager-advanced/') + 'application/assets/images/shell/';
  return base + filename;
}

export default function App() {
  const fmOnlyAccess = isFmOnlyAccess();
  const [activeTab, changeTab] = useHashNavigation();
  const hasPro = window.afmReact?.hasPro || false;
  const hasFileLogs = window.afmReact?.hasFileLogs || false;
  const pricingUrl = window.afmReact?.pricingUrl || 'https://advancedfilemanager.com/pricing/';

  useEffect(() => {
    if (!fmOnlyAccess) {
      return;
    }
    if (activeTab !== 'filemanager') {
      changeTab('filemanager');
    }
  }, [fmOnlyAccess, activeTab, changeTab]);

  const prevTabRef = useRef(activeTab);

  useEffect(() => {
    const prev = prevTabRef.current;
    prevTabRef.current = activeTab;

    if (prev === 'settings' && activeTab !== 'settings') {
      sessionStorage.setItem('afm-settings-subtab', 'general-settings');
    }
    if (prev === 'notifications' && activeTab !== 'notifications') {
      sessionStorage.setItem('afm-notifications-subtab', 'email');
    }
    if (prev === 'extension' && activeTab !== 'extension') {
      sessionStorage.removeItem('afm-extension-integration');
    }
  }, [activeTab]);

  const freeVersion = window.afmReact?.version || '6.0.1';
  const proVersion = window.afmReact?.proVersion;

  const allTabs = [
    { id: 'dashboard', label: __( 'Dashboard', 'file-manager-advanced' ), icon: 'dashboard' },
    { id: 'filemanager', label: __( 'File Manager', 'file-manager-advanced' ), icon: 'filemanager' },
    { id: 'settings', label: __( 'Settings', 'file-manager-advanced' ), icon: 'settings' },
  ];
  if (hasPro) {
    if (hasFileLogs) {
      allTabs.push({ id: 'logs', label: __( 'Logs', 'file-manager-advanced' ), icon: 'logs' });
    }
    allTabs.push({ id: 'notifications', label: __( 'Notifications', 'file-manager-advanced' ), icon: 'notifications' });
    allTabs.push({ id: 'extension', label: __( 'Integrations', 'file-manager-advanced' ), icon: 'extension' });
  } else {
    allTabs.push({ id: 'logs', label: __( 'Logs', 'file-manager-advanced' ), icon: 'logs' });
    allTabs.push({ id: 'notifications', label: __( 'Notifications', 'file-manager-advanced' ), icon: 'notifications' });
    allTabs.push({ id: 'extension', label: __( 'Integrations', 'file-manager-advanced' ), icon: 'extension' });
  }
  allTabs.push({ id: 'docs', label: __( 'Documentation', 'file-manager-advanced' ), icon: 'docs' });
  const tabs = fmOnlyAccess ? allTabs.filter((tab) => tab.id === 'filemanager') : allTabs;

  return (
    <div className="afm-admin-shell">
      {/* Header — Figma 749:8778 */}
      <div className="afm-header-banner">
        <div className="afm-header-banner__brand">
          <img
            className="afm-header-banner__logo"
            src={getShellAssetUrl('logo.svg')}
            alt={__( 'Advanced File Manager', 'file-manager-advanced' )}
            width={240}
            height={40}
          />
        </div>
        <div className="afm-header-versions">
          <span className="afm-version-badge afm-version-badge--free">
            FREE v{freeVersion}
          </span>
          {proVersion ? (
            <span className="afm-version-badge afm-version-badge--pro">
              PRO v{proVersion}
            </span>
          ) : null}
        </div>
      </div>

      {/* Nav bar — Figma 749:8813 */}
      {!fmOnlyAccess && (
        <div className="afm-topbar">
          <div className="afm-pills-bar">
            <div className="afm-pills">
              {tabs.map((tab) => {
                const isActive = activeTab === tab.id;
                const tabHref = tab.id === 'settings' ? '#/settings/general-settings' : `#/${tab.id}`;
                return (
                  <a
                    key={tab.id}
                    className={`afm-pill${isActive ? ' is-active' : ''}`}
                    href={tabHref}
                    onClick={(e) => {
                      e.preventDefault();
                      if (tab.id === 'filemanager' && activeTab !== 'filemanager') {
                        // Clear Integrations/OAuth restore state so reload cannot snap hash back.
                        sessionStorage.setItem('afm-active-tab', 'filemanager');
                        sessionStorage.setItem('afm-force-filemanager', 'true');
                        sessionStorage.removeItem('afm-should-restore-tab');
                        sessionStorage.removeItem('afm-extension-integration');
                        sessionStorage.removeItem('afm-oauth-redirect');
                        sessionStorage.removeItem('afm-oauth-redirect-hash');
                        sessionStorage.removeItem('afm-extension-hash-just-set');
                        try {
                          const params = new URLSearchParams(window.location.search);
                          [
                            'onedrive_connected', 'onedrive_disconnected', 'onedrive_error',
                            'dropbox_connected', 'dropbox_disconnected', 'dropbox_error',
                            'googledrive_connected', 'googledrive_disconnected', 'googledrive_error',
                            'pcloud_connected', 'pcloud_disconnected', 'pcloud_error',
                            'redirect_hash', 'redirect_to', 'error_msg',
                          ].forEach((key) => params.delete(key));
                          const action = params.get('action');
                          if (action && String(action).indexOf('disconnect-') === 0) {
                            params.delete('action');
                          }
                          const qs = params.toString();
                          const url = `${window.location.pathname}${qs ? `?${qs}` : ''}#/filemanager`;
                          if (window.history && window.history.replaceState) {
                            window.history.replaceState(null, '', url);
                          } else {
                            window.location.hash = '#/filemanager';
                          }
                        } catch (err) {
                          window.location.hash = '#/filemanager';
                        }
                        window.location.reload();
                        return;
                      }
                      changeTab(tab.id);
                    }}
                  >
                    <Icon name={tab.icon} active={isActive} />
                    <span className="afm-pill__label">{tab.label}</span>
                  </a>
                );
              })}
              {!hasPro && (
                <a
                  className="afm-pill afm-pill-pro"
                  href={pricingUrl}
                  target="_blank"
                  rel="noopener noreferrer"
                  onClick={(e) => {
                    e.preventDefault();
                    window.open(pricingUrl, '_blank');
                  }}
                >
                  <Icon name="pro" />
                  <span className="afm-pill__label">{__( 'Get Pro', 'file-manager-advanced' )}</span>
                </a>
              )}
            </div>
          </div>
        </div>
      )}

      <AfmTabErrorBoundary>
      <Suspense fallback={
        <div className="afm-tab-panel" style={{ padding: '50px', display: 'flex', justifyContent: 'center' }}>
          <div className="spinner is-active" style={{ float: 'none' }}></div>
        </div>
      }>
        {!fmOnlyAccess && activeTab === 'dashboard' && (
          <div className="afm-tab-panel">
            <Dashboard />
          </div>
        )}

        <div
          className="afm-tab-panel afm-tab-panel--filemanager"
          style={{ display: activeTab === 'filemanager' || fmOnlyAccess ? 'block' : 'none' }}
        >
          <FileManagerPanel activeTab={fmOnlyAccess ? 'filemanager' : activeTab} />
        </div>

        {!fmOnlyAccess && activeTab === 'settings' && (
          <SettingsPanel />
        )}

        {!fmOnlyAccess && !hasPro && activeTab === 'logs' && <ProTabUpsell tabKey="logs" />}

        {!fmOnlyAccess && !hasPro && activeTab === 'notifications' && (
          <ProTabUpsell tabKey="notifications" />
        )}

        {!fmOnlyAccess && !hasPro && activeTab === 'extension' && (
          <ProTabUpsell tabKey="extension" />
        )}

        {!fmOnlyAccess && hasPro && hasFileLogs && activeTab === 'logs' && (
          <ProAdminPanel panelKey="LogsPanel" />
        )}

        {!fmOnlyAccess && hasPro && activeTab === 'notifications' && (
          <ProAdminPanel panelKey="NotificationsPanel" />
        )}

        {!fmOnlyAccess && hasPro && activeTab === 'extension' && (
          <ProAdminPanel panelKey="IntegrationsPanel" />
        )}

        {!fmOnlyAccess && activeTab === 'docs' && (
          <div className="afm-tab-panel">
            <DocumentationPanel />
          </div>
        )}
      </Suspense>
      </AfmTabErrorBoundary>
    </div>
  );
}
