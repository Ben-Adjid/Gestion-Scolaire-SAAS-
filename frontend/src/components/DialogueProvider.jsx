import { createContext, useCallback, useContext, useState } from 'react'
import Modal from './Modal'

// Fenêtre de confirmation et de saisie, dans le style de l'application (remplace les boîtes natives du navigateur).
const DialogueContext = createContext(null)

export function DialogueProvider({ children }) {
  const [etat, setEtat] = useState(null)

  // Ouvre la fenêtre et renvoie une promesse : true / false pour une confirmation, texte ou null pour une saisie.
  const demander = useCallback((options) => new Promise((resolve) => {
    setEtat({
      titre: 'Confirmer',
      message: '',
      libelleOui: 'Confirmer',
      libelleNon: 'Annuler',
      dangereux: false,
      saisie: false,
      valeurInitiale: '',
      placeholder: '',
      ...options,
      valeur: options.valeurInitiale ?? '',
      resoudre: resolve,
    })
  }), [])

  const fermer = (resultat) => {
    etat?.resoudre(resultat)
    setEtat(null)
  }

  const valider = () => {
    if (etat.saisie) fermer(etat.valeur.trim() === '' ? null : etat.valeur)
    else fermer(true)
  }

  return (
    <DialogueContext.Provider value={demander}>
      {children}
      <Modal
        open={Boolean(etat)}
        title={etat?.titre}
        onClose={() => fermer(etat?.saisie ? null : false)}
        size="sm"
        footer={
          <>
            <button type="button" className="btn btn--ghost" onClick={() => fermer(etat?.saisie ? null : false)}>
              {etat?.libelleNon}
            </button>
            <button
              type="button"
              className={etat?.dangereux ? 'btn btn--danger' : 'btn btn--primary'}
              onClick={valider}
              disabled={etat?.saisie && etat?.valeur.trim() === ''}
            >
              {etat?.libelleOui}
            </button>
          </>
        }
      >
        {etat && (
          <div className="confirm-message">
            <div className="confirm-icon" aria-hidden="true">{etat.dangereux ? '!' : '?'}</div>
            <div className="u-flex-1">
              {etat.message && <p className="u-margin-0-0-12px">{etat.message}</p>}
              {etat.saisie && (
                <input
                  autoFocus
                  className="input u-width-100"
                  value={etat.valeur}
                  placeholder={etat.placeholder}
                  onChange={(e) => setEtat({ ...etat, valeur: e.target.value })}
                  onKeyDown={(e) => { if (e.key === 'Enter' && e.currentTarget.value.trim() !== '') valider() }}
                 
                />
              )}
            </div>
          </div>
        )}
      </Modal>
    </DialogueContext.Provider>
  )
}

// Hook : const demander = useDialogue(); if (!(await demander({ message: '…', dangereux: true }))) return
export function useDialogue() {
  const demander = useContext(DialogueContext)
  if (!demander) throw new Error('useDialogue doit être utilisé dans DialogueProvider')
  return demander
}
