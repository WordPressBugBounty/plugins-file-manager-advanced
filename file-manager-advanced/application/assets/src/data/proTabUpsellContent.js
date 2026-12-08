import { __ } from '../i18n';

const assetBase = () =>
  `${window.afmReact?.pluginUrl || window.afm_object?.plugin_url || '/wp-content/plugins/file-manager-advanced/'}application/assets/images/pro-tabs/`;

export const PRO_TAB_UPSELL_CONTENT = {
  logs: {
    title: __( 'Activity Logs', 'file-manager-advanced' ),
    description: __( 'Track file activity and see exactly who made changes to your website.', 'file-manager-advanced' ),
    features: [
      [
        __( 'Track file uploads, edits, and deletions.', 'file-manager-advanced' ),
        __( 'See who changed a file and when.', 'file-manager-advanced' ),
      ],
      [
        __( 'Search and filter file activity.', 'file-manager-advanced' ),
        __( 'Quickly investigate unexpected changes.', 'file-manager-advanced' ),
      ],
    ],
    shots: [
      {
        src: 'logs-file-activity-history.png',
        alt: __( 'File Activity History', 'file-manager-advanced' ),
        caption: __( 'File Activity History', 'file-manager-advanced' ),
      },
      {
        src: 'logs-activity-details.png',
        alt: __( 'Activity Details View', 'file-manager-advanced' ),
        caption: __( 'Activity Details View', 'file-manager-advanced' ),
      },
    ],
    utmMedium: 'activity_logs_tab',
  },
  notifications: {
    title: __( 'Notification', 'file-manager-advanced' ),
    description: __( 'Stay informed when important file changes happen on your WordPress website.', 'file-manager-advanced' ),
    features: [
      [
        __( 'Receive notifications directly by email.', 'file-manager-advanced' ),
        __( 'Get alerts when files or folders are created or deleted.', 'file-manager-advanced' ),
      ],
      [
        __( 'Customize alert messages with file and user details.', 'file-manager-advanced' ),
        __( 'Send alerts to Slack channels.', 'file-manager-advanced' ),
      ],
    ],
    shots: [
      {
        src: 'notifications-email.png',
        alt: __( 'Email Notification Settings', 'file-manager-advanced' ),
        caption: __( 'Email Notification Settings', 'file-manager-advanced' ),
      },
      {
        src: 'notifications-slack.png',
        alt: __( 'Slack Notifications', 'file-manager-advanced' ),
        caption: __( 'Slack Notifications', 'file-manager-advanced' ),
      },
    ],
    utmMedium: 'notifications_tab',
  },
  extension: {
    title: __( 'Integrations', 'file-manager-advanced' ),
    description: __( 'Connect your cloud storage to WordPress and manage files without switching between platforms.', 'file-manager-advanced' ),
    features: [
      [
        __( 'Connect Google Drive, Dropbox, OneDrive, and more.', 'file-manager-advanced' ),
        __( 'Access Amazon S3, Cloudflare R2, and other cloud storage.', 'file-manager-advanced' ),
      ],
      [
        __( 'Upload, browse, and organize files from WordPress.', 'file-manager-advanced' ),
        __( 'Save time by managing everything in one place.', 'file-manager-advanced' ),
      ],
    ],
    shots: [
      {
        src: 'integrations-screen.png',
        alt: __( 'Integration Screen', 'file-manager-advanced' ),
        caption: __( 'Integration Screen', 'file-manager-advanced' ),
      },
      {
        src: 'integrations-onedrive.png',
        alt: __( 'Connect OneDrive', 'file-manager-advanced' ),
        caption: __( 'Connect OneDrive', 'file-manager-advanced' ),
      },
      {
        src: 'integrations-github.png',
        alt: __( 'Connect GitHub', 'file-manager-advanced' ),
        caption: __( 'Connect GitHub', 'file-manager-advanced' ),
      },
    ],
    utmMedium: 'integrations_tab',
    shotsLayout: 'triple',
  },
};

export function getProTabShotUrl(filename) {
  return assetBase() + filename;
}

export function getProTabShotFullUrl(thumbFilename) {
  const fullName = thumbFilename.replace(/\.png$/i, '-full.png');
  return assetBase() + fullName;
}
