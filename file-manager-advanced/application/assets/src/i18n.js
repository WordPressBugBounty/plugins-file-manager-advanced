/**
 * Re-export WordPress i18n for Free React admin.
 * Call sites must use literal text + literal domain for catalog extraction (G00-003):
 *   import { __ } from '../i18n';
 *   __( 'Label', 'file-manager-advanced' )
 */
export { __, _x, sprintf } from '@wordpress/i18n';
