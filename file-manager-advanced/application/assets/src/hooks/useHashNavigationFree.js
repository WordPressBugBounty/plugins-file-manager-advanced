import { useEffect, useState } from 'react';
import { getTabFromHash, setHash } from '../utils/hash';
import { isFmOnlyAccess } from '../utils/access';

const VALID_TABS = ['dashboard', 'filemanager', 'settings', 'docs'];

function normalizeTab(raw) {
  if (!raw) return '';
  const tab = String(raw).toLowerCase();
  return VALID_TABS.includes(tab) ? tab : '';
}

export function useHashNavigationFree() {
  const [activeTab, setActiveTab] = useState(() => {
    if (isFmOnlyAccess()) {
      return 'filemanager';
    }

    const initialTab = normalizeTab(getTabFromHash());
    if (initialTab) {
      return initialTab;
    }

    setHash('dashboard');
    return 'dashboard';
  });

  useEffect(() => {
    function handleHashChange() {
      const hashTab = normalizeTab(getTabFromHash());
      if (!hashTab) {
        setHash('dashboard');
        setActiveTab('dashboard');
        return;
      }

      setActiveTab(hashTab);
    }

    window.addEventListener('hashchange', handleHashChange);
    return () => window.removeEventListener('hashchange', handleHashChange);
  }, []);

  const changeTab = (tab) => {
    if (isFmOnlyAccess()) {
      setHash('filemanager');
      setActiveTab('filemanager');
      return;
    }

    const next = normalizeTab(tab) || 'dashboard';
    setHash(next);
    setActiveTab(next);
  };

  return [activeTab, changeTab];
}
