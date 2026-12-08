import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
import App from './App'
import { AuthProvider } from './context/AuthContext'
import { EtablissementProvider } from './context/EtablissementContext'
import { ToastProvider } from './components/Toast'
import { DialogueProvider } from './components/DialogueProvider'
import './index.css'

createRoot(document.getElementById('root')).render(
  <StrictMode>
    <BrowserRouter future={{ v7_startTransition: true, v7_relativeSplatPath: true }}>
      <AuthProvider>
        <EtablissementProvider>
          <ToastProvider>
            <DialogueProvider>
              <App />
            </DialogueProvider>
          </ToastProvider>
        </EtablissementProvider>
      </AuthProvider>
    </BrowserRouter>
  </StrictMode>
)

// Installation de l'application (PWA) : seulement en production, sans bloquer le démarrage.
if ('serviceWorker' in navigator && import.meta.env.PROD) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('/sw.js').catch(() => {})
  })
}
