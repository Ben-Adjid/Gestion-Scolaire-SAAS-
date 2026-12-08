import { useState } from 'react'
import PageHeader from '../components/PageHeader'
import { useAuth } from '../context/AuthContext'
import Appels from './Appels'
import Absences from './Absences'
import Convocations from './Convocations'
import AppelsAConfirmer from './AppelsAConfirmer'
import ExportAbsencesJour from '../components/ExportAbsencesJour'
import { aLeRole } from '../utils/roles'

// Onglets visibles selon les droits du serveur (routes appels, convocations et confirmation).
const ONGLETS = [
  { id: 'appel', libelle: 'Appel du jour', roles: ['admin', 'censeur', 'cpe', 'surveillant', 'enseignant'] },
  { id: 'a-confirmer', libelle: 'À confirmer', roles: ['admin', 'censeur', 'cpe'] },
  { id: 'historique', libelle: 'Historique', roles: ['admin', 'proviseur', 'censeur', 'cpe', 'surveillant', 'secretaire'] },
  { id: 'convocations', libelle: 'Convocations', roles: ['admin', 'proviseur', 'censeur', 'cpe'] },
]

export default function Presences() {
  const { user } = useAuth()
  const isTeacher = user?.role === 'enseignant'
  const disponibles = ONGLETS.filter((o) => aLeRole(user?.role, o.roles))
  const [tab, setTab] = useState(disponibles[0]?.id || 'historique')

  return (
    <div>
      <PageHeader
        title="Présences & Absences"
        subtitle={
          isTeacher
            ? "Faites l'appel du jour pour vos classes."
            : "Appel du jour et historique des absences des élèves."
        }
      />

      {!isTeacher && disponibles.length > 1 && (
        <div className="tabs">
          {disponibles.map((o) => (
            <button
              key={o.id}
              type="button"
              className={`tab ${tab === o.id ? 'tab--active' : ''}`}
              onClick={() => setTab(o.id)}
            >
              {o.libelle}
            </button>
          ))}
        </div>
      )}

      {!isTeacher && aLeRole(user?.role, ['admin', 'proviseur', 'censeur', 'cpe', 'surveillant', 'secretaire']) && (
        <ExportAbsencesJour />
      )}

      {isTeacher || tab === 'appel' ? (
        <Appels />
      ) : tab === 'a-confirmer' ? (
        <AppelsAConfirmer />
      ) : tab === 'historique' ? (
        <Absences />
      ) : (
        <Convocations />
      )}
    </div>
  )
}
