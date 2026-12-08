import { useEffect, useState } from 'react'
import { santePlateformeApi } from '../api/endpoints'
import Spinner from './Spinner'
import Alert from './Alert'

const LIBELLES_ROLES = {
  super_admin: 'Super administrateurs', admin: 'Administrateurs', proviseur: 'Proviseurs', censeur: 'Censeurs',
  cpe: 'CPE', surveillant: 'Surveillants', enseignant: 'Enseignants', secretaire: 'Secrétaires',
  gestionnaire: 'Gestionnaires', agent_comptable: 'Agents comptables', responsable_it: 'Responsables IT', parent: 'Parents',
}

/** Indicateurs de santé de la plateforme : comptes, connexions, erreurs serveur, support ouvert. */
export default function SantePlateforme() {
  const [donnees, setDonnees] = useState(null)
  const [erreur, setErreur] = useState(null)

  useEffect(() => {
    santePlateformeApi.index().then((res) => setDonnees(res.data)).catch((err) => setErreur(err.message))
  }, [])

  if (erreur) return <Alert>{erreur}</Alert>
  if (!donnees) return <Spinner />

  return (
    <div>
      <div className="stat-grid stat-grid--4">
        <div className="stat-card"><span>Connexions (24 h)</span><strong>{donnees.connexions_24_heures}</strong></div>
        <div className="stat-card"><span>Échecs de connexion (24 h)</span><strong>{donnees.echecs_connexion_24_heures}</strong></div>
        <div className="stat-card"><span>Erreurs serveur (24 h)</span><strong>{donnees.erreurs_serveur_24_heures}</strong></div>
        <div className="stat-card"><span>Demandes de support ouvertes</span><strong>{donnees.support_ouvert}</strong></div>
      </div>

      <h3 className="u-margin-bottom-8">Comptes par rôle</h3>
      <div className="table-wrapper">
        <table className="table">
          <thead><tr><th>Rôle</th><th>Comptes</th></tr></thead>
          <tbody>
            {Object.entries(donnees.utilisateurs_par_role).map(([role, nombre]) => (
              <tr key={role}><td>{LIBELLES_ROLES[role] || role}</td><td>{nombre}</td></tr>
            ))}
          </tbody>
        </table>
      </div>

      <h3 className="u-margin-bottom-8">Dernières erreurs serveur</h3>
      {donnees.dernieres_erreurs.length === 0 ? (
        <p>Aucune erreur enregistrée.</p>
      ) : (
        <div className="table-wrapper">
          <table className="table">
            <thead><tr><th>Dernière fois</th><th>Occurrences</th><th>Message</th></tr></thead>
            <tbody>
              {donnees.dernieres_erreurs.map((e, i) => (
                <tr key={i}><td>{e.derniere_fois}</td><td>{e.occurrences}</td><td>{e.message}</td></tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  )
}
