import React from 'react';
import { __ } from '../i18n';

export default function DocumentationPanel() {
  return (
    <div className="afm-tab-panel">
      <div className="wrap" style={{ background: '#fff', padding: '30px', maxWidth: '1200px', margin: '0 auto' }}>
        <h1 style={{ fontSize: '28px', fontWeight: 600, color: '#0f172a', marginBottom: '10px' }}>{__( 'Documentation', 'file-manager-advanced' )}</h1>
        <p style={{ fontSize: '16px', color: '#666', marginBottom: '30px' }}>{__( 'Everything you need to know about Advanced File Manager. Browse our guides and examples to get started.', 'file-manager-advanced' )}</p>
        
        {/* Documentation Preview Grid */}
        <div style={{
          display: 'grid',
          gridTemplateColumns: 'repeat(3, 1fr)',
          gap: '20px',
          marginBottom: '40px'
        }}>
          {/* Getting Started Card */}
          <div style={{
            background: '#fff',
            border: '1px solid #e5e5e5',
            borderRadius: '8px',
            padding: '24px',
            boxShadow: '0 1px 3px rgba(0,0,0,0.1)',
            transition: 'box-shadow 0.2s'
          }}
          onMouseEnter={(e) => {
            e.currentTarget.style.boxShadow = '0 4px 6px rgba(0,0,0,0.1)';
          }}
          onMouseLeave={(e) => {
            e.currentTarget.style.boxShadow = '0 1px 3px rgba(0,0,0,0.1)';
          }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: '12px', marginBottom: '16px' }}>
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#3F6972" strokeWidth="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
                <polyline points="10 9 9 9 8 9"></polyline>
              </svg>
              <h3 style={{ fontSize: '18px', fontWeight: 600, color: '#0f172a', margin: 0 }}>{__( 'Getting Started', 'file-manager-advanced' )}</h3>
            </div>
            <p style={{ fontSize: '14px', color: '#666', marginBottom: '12px', fontWeight: 500 }}>{__( '2 Topics', 'file-manager-advanced' )}</p>
            <ul style={{ listStyle: 'none', padding: 0, margin: '0 0 16px 0' }}>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> {__( 'Installation', 'file-manager-advanced' )}
              </li>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> {__( 'Settings', 'file-manager-advanced' )}
              </li>
            </ul>
            <a
              href="https://advancedfilemanager.com/docs/getting-started/"
              target="_blank"
              rel="noopener noreferrer"
              style={{
                fontSize: '14px',
                color: '#3F6972',
                textDecoration: 'none',
                fontWeight: 500,
                display: 'inline-flex',
                alignItems: 'center',
                gap: '6px'
              }}
              onMouseEnter={(e) => {
                e.currentTarget.style.textDecoration = 'underline';
              }}
              onMouseLeave={(e) => {
                e.currentTarget.style.textDecoration = 'none';
              }}
            >
              {__( 'View More', 'file-manager-advanced' )}
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                <polyline points="9 18 15 12 9 6"></polyline>
              </svg>
            </a>
          </div>

          {/* Shortcodes Card */}
          <div style={{
            background: '#fff',
            border: '1px solid #e5e5e5',
            borderRadius: '8px',
            padding: '24px',
            boxShadow: '0 1px 3px rgba(0,0,0,0.1)',
            transition: 'box-shadow 0.2s'
          }}
          onMouseEnter={(e) => {
            e.currentTarget.style.boxShadow = '0 4px 6px rgba(0,0,0,0.1)';
          }}
          onMouseLeave={(e) => {
            e.currentTarget.style.boxShadow = '0 1px 3px rgba(0,0,0,0.1)';
          }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: '12px', marginBottom: '16px' }}>
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#3F6972" strokeWidth="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
                <polyline points="10 9 9 9 8 9"></polyline>
              </svg>
              <h3 style={{ fontSize: '18px', fontWeight: 600, color: '#0f172a', margin: 0 }}>{__( 'Shortcodes', 'file-manager-advanced' )}</h3>
            </div>
            <p style={{ fontSize: '14px', color: '#666', marginBottom: '12px', fontWeight: 500 }}>{__( '5 Topics', 'file-manager-advanced' )}</p>
            <ul style={{ listStyle: 'none', padding: 0, margin: '0 0 16px 0' }}>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> {__( 'Logged In Users', 'file-manager-advanced' )}
              </li>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> {__( 'Non Logged in Users', 'file-manager-advanced' )}
              </li>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> {__( 'User Roles', 'file-manager-advanced' )}
              </li>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> {__( 'Users', 'file-manager-advanced' )}
              </li>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> {__( 'Multiple Shortcodes', 'file-manager-advanced' )}
              </li>
            </ul>
            <a
              href="https://advancedfilemanager.com/docs/shortcodes/"
              target="_blank"
              rel="noopener noreferrer"
              style={{
                fontSize: '14px',
                color: '#3F6972',
                textDecoration: 'none',
                fontWeight: 500,
                display: 'inline-flex',
                alignItems: 'center',
                gap: '6px'
              }}
              onMouseEnter={(e) => {
                e.currentTarget.style.textDecoration = 'underline';
              }}
              onMouseLeave={(e) => {
                e.currentTarget.style.textDecoration = 'none';
              }}
            >
              {__( 'View More', 'file-manager-advanced' )}
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                <polyline points="9 18 15 12 9 6"></polyline>
              </svg>
            </a>
          </div>

          {/* Shortcode Parameters Card */}
          <div style={{
            background: '#fff',
            border: '1px solid #e5e5e5',
            borderRadius: '8px',
            padding: '24px',
            boxShadow: '0 1px 3px rgba(0,0,0,0.1)',
            transition: 'box-shadow 0.2s'
          }}
          onMouseEnter={(e) => {
            e.currentTarget.style.boxShadow = '0 4px 6px rgba(0,0,0,0.1)';
          }}
          onMouseLeave={(e) => {
            e.currentTarget.style.boxShadow = '0 1px 3px rgba(0,0,0,0.1)';
          }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: '12px', marginBottom: '16px' }}>
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#3F6972" strokeWidth="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
                <polyline points="10 9 9 9 8 9"></polyline>
              </svg>
              <h3 style={{ fontSize: '18px', fontWeight: 600, color: '#0f172a', margin: 0 }}>{__( 'Shortcode Parameters', 'file-manager-advanced' )}</h3>
            </div>
            <p style={{ fontSize: '14px', color: '#666', marginBottom: '12px', fontWeight: 500 }}>{__( '4 Topics', 'file-manager-advanced' )}</p>
            <ul style={{ listStyle: 'none', padding: 0, margin: '0 0 16px 0' }}>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> {__( 'List of Parameters', 'file-manager-advanced' )}
              </li>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> {__( 'Themes', 'file-manager-advanced' )}
              </li>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> {__( 'Languages', 'file-manager-advanced' )}
              </li>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> {__( 'Operations', 'file-manager-advanced' )}
              </li>
            </ul>
            <a
              href="https://advancedfilemanager.com/docs/shortcode-parameters/"
              target="_blank"
              rel="noopener noreferrer"
              style={{
                fontSize: '14px',
                color: '#3F6972',
                textDecoration: 'none',
                fontWeight: 500,
                display: 'inline-flex',
                alignItems: 'center',
                gap: '6px'
              }}
              onMouseEnter={(e) => {
                e.currentTarget.style.textDecoration = 'underline';
              }}
              onMouseLeave={(e) => {
                e.currentTarget.style.textDecoration = 'none';
              }}
            >
              {__( 'View More', 'file-manager-advanced' )}
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                <polyline points="9 18 15 12 9 6"></polyline>
              </svg>
            </a>
          </div>

          {/* Advanced Functionality Card */}
          <div style={{
            background: '#fff',
            border: '1px solid #e5e5e5',
            borderRadius: '8px',
            padding: '24px',
            boxShadow: '0 1px 3px rgba(0,0,0,0.1)',
            transition: 'box-shadow 0.2s'
          }}
          onMouseEnter={(e) => {
            e.currentTarget.style.boxShadow = '0 4px 6px rgba(0,0,0,0.1)';
          }}
          onMouseLeave={(e) => {
            e.currentTarget.style.boxShadow = '0 1px 3px rgba(0,0,0,0.1)';
          }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: '12px', marginBottom: '16px' }}>
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#3F6972" strokeWidth="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
                <polyline points="10 9 9 9 8 9"></polyline>
              </svg>
              <h3 style={{ fontSize: '18px', fontWeight: 600, color: '#0f172a', margin: 0 }}>{__( 'Advanced Functionality', 'file-manager-advanced' )}</h3>
            </div>
            <p style={{ fontSize: '14px', color: '#666', marginBottom: '12px', fontWeight: 500 }}>{__( '4 Topics', 'file-manager-advanced' )}</p>
            <ul style={{ listStyle: 'none', padding: 0, margin: '0 0 16px 0' }}>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> {__( 'Adminer (Data Manager)', 'file-manager-advanced' )}
              </li>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> {__( 'Gutenberg Block Support', 'file-manager-advanced' )}
              </li>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> {__( 'Email Notifications', 'file-manager-advanced' )}
              </li>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> {__( 'Slack Notifications', 'file-manager-advanced' )}
              </li>
            </ul>
            <a
              href="https://advancedfilemanager.com/docs/advanced-functionality/"
              target="_blank"
              rel="noopener noreferrer"
              style={{
                fontSize: '14px',
                color: '#3F6972',
                textDecoration: 'none',
                fontWeight: 500,
                display: 'inline-flex',
                alignItems: 'center',
                gap: '6px'
              }}
              onMouseEnter={(e) => {
                e.currentTarget.style.textDecoration = 'underline';
              }}
              onMouseLeave={(e) => {
                e.currentTarget.style.textDecoration = 'none';
              }}
            >
              {__( 'View More', 'file-manager-advanced' )}
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                <polyline points="9 18 15 12 9 6"></polyline>
              </svg>
            </a>
          </div>

          {/* Integrations Card */}
          <div style={{
            background: '#fff',
            border: '1px solid #e5e5e5',
            borderRadius: '8px',
            padding: '24px',
            boxShadow: '0 1px 3px rgba(0,0,0,0.1)',
            transition: 'box-shadow 0.2s'
          }}
          onMouseEnter={(e) => {
            e.currentTarget.style.boxShadow = '0 4px 6px rgba(0,0,0,0.1)';
          }}
          onMouseLeave={(e) => {
            e.currentTarget.style.boxShadow = '0 1px 3px rgba(0,0,0,0.1)';
          }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: '12px', marginBottom: '16px' }}>
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#3F6972" strokeWidth="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
                <polyline points="10 9 9 9 8 9"></polyline>
              </svg>
              <h3 style={{ fontSize: '18px', fontWeight: 600, color: '#0f172a', margin: 0 }}>{__( 'Integrations', 'file-manager-advanced' )}</h3>
            </div>
            <p style={{ fontSize: '14px', color: '#666', marginBottom: '12px', fontWeight: 500 }}>{__( '8 Topics', 'file-manager-advanced' )}</p>
            <ul style={{ listStyle: 'none', padding: 0, margin: '0 0 16px 0' }}>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> Dropbox
              </li>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> Google Drive
              </li>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> OneDrive
              </li>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> Slack
              </li>
              <li style={{ fontSize: '14px', color: '#666', marginBottom: '8px', display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ color: '#3F6972' }}>&gt;</span> Amazon S3
              </li>
            </ul>
            <a
              href="https://advancedfilemanager.com/docs/integrations/"
              target="_blank"
              rel="noopener noreferrer"
              style={{
                fontSize: '14px',
                color: '#3F6972',
                textDecoration: 'none',
                fontWeight: 500,
                display: 'inline-flex',
                alignItems: 'center',
                gap: '6px'
              }}
              onMouseEnter={(e) => {
                e.currentTarget.style.textDecoration = 'underline';
              }}
              onMouseLeave={(e) => {
                e.currentTarget.style.textDecoration = 'none';
              }}
            >
              {__( 'View More', 'file-manager-advanced' )}
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                <polyline points="9 18 15 12 9 6"></polyline>
              </svg>
            </a>
          </div>
        </div>

        {/* Help Section */}
        <div style={{
          background: '#f0f7f9',
          borderRadius: '12px',
          padding: '32px',
          marginTop: '40px',
          display: 'flex',
          alignItems: 'center',
          gap: '24px'
        }}>
          <div style={{
            width: '48px',
            height: '48px',
            borderRadius: '8px',
            background: '#3F6972',
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'center',
            flexShrink: 0
          }}>
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" strokeWidth="2">
              <polyline points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polyline>
            </svg>
          </div>
          <div style={{ flex: 1 }}>
            <h3 style={{ fontSize: '20px', fontWeight: 600, color: '#0f172a', marginBottom: '8px' }}>{__( 'Need More Help?', 'file-manager-advanced' )}</h3>
            <p style={{ fontSize: '14px', color: '#666', margin: 0, lineHeight: '1.6' }}>{__( 'Explore our complete documentation library for detailed guides, tutorials, and best practices.', 'file-manager-advanced' )}</p>
          </div>
          <div style={{ display: 'flex', gap: '12px', flexShrink: 0 }}>
            <a
              href="https://advancedfilemanager.com/docs/"
              target="_blank"
              rel="noopener noreferrer"
              style={{
                display: 'inline-flex',
                alignItems: 'center',
                gap: '8px',
                background: '#3F6972',
                color: '#fff',
                padding: '12px 24px',
                borderRadius: '6px',
                textDecoration: 'none',
                fontSize: '14px',
                fontWeight: 600,
                transition: 'all 0.2s'
              }}
              onMouseEnter={(e) => {
                e.currentTarget.style.background = '#2d555e';
              }}
              onMouseLeave={(e) => {
                e.currentTarget.style.background = '#3F6972';
              }}
            >
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
                <polyline points="15 3 21 3 21 9"></polyline>
                <line x1="10" y1="14" x2="21" y2="3"></line>
              </svg>
              {__( 'View All Docs', 'file-manager-advanced' )}
            </a>
            <a
              href="https://objectsws.atlassian.net/servicedesk/customer/portal/37"
              target="_blank"
              rel="noopener noreferrer"
              style={{
                display: 'inline-flex',
                alignItems: 'center',
                gap: '8px',
                background: '#f5f5f5',
                color: '#666',
                padding: '12px 24px',
                borderRadius: '6px',
                textDecoration: 'none',
                fontSize: '14px',
                fontWeight: 600,
                transition: 'all 0.2s'
              }}
              onMouseEnter={(e) => {
                e.currentTarget.style.background = '#e5e5e5';
              }}
              onMouseLeave={(e) => {
                e.currentTarget.style.background = '#f5f5f5';
              }}
            >
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                <circle cx="12" cy="12" r="10"></circle>
                <polyline points="12 6 12 12 16 14"></polyline>
              </svg>
              {__( 'Get Support', 'file-manager-advanced' )}
            </a>
          </div>
        </div>
      </div>
    </div>
  );
}

