import React from 'react';
import { __ } from '../i18n';

export default class AfmTabErrorBoundary extends React.Component {
  constructor(props) {
    super(props);
    this.state = { hasError: false };
  }

  static getDerivedStateFromError() {
    return { hasError: true };
  }

  componentDidCatch(error, info) {
    // eslint-disable-next-line no-console
    console.error('AFM tab panel error:', error, info);
  }

  render() {
    if (this.state.hasError) {
      return (
        <div className="afm-tab-panel">
          <div className="notice notice-error">
            <p>
              {__( 'This screen could not be loaded. Please refresh the page or open File Manager again.', 'file-manager-advanced' )}
            </p>
          </div>
        </div>
      );
    }
    return this.props.children;
  }
}
