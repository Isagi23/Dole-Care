import React from 'react';
import { createRoot } from 'react-dom/client';
import { DashboardApp } from './dashboard/DashboardApp';
import type { DashboardPayload } from './dashboard/types';

const mountEl = document.getElementById('dole-dashboard-root');
const dataEl = document.getElementById('dole-dashboard-data');

if (mountEl && dataEl?.textContent) {
  try {
    const payload = JSON.parse(dataEl.textContent) as DashboardPayload;
    createRoot(mountEl).render(
      <React.StrictMode>
        <DashboardApp data={payload} />
      </React.StrictMode>,
    );
  } catch (err) {
    console.error('Failed to mount DOLE-CARE dashboard:', err);
  }
}
