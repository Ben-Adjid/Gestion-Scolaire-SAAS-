import { useEffect, useState } from 'react'
import { auditsApi } from '../api/endpoints'
import Spinner from './Spinner'
import Alert from './Alert'
import EmptyState from './EmptyState'

/** Journal de sécurité : tentatives de connexion échouées (7 jours) et dernières connexions par compte. */
export default function ConnexionsSecurite() {
  const [donnees, setDonnees] = useState(null)
  const [erreur, setErreur] = useState(null)

  useEffect(() => {
    auditsApi.connexions().then((res) => setDonnees(res.data)).catch((err) => setErreur(err.message))
  }, [])

  return (
    <section className="card" aria-labelledby="connexions-titre">
      <div className="card-body">
        <h2 id="connexions-titre" className="u-margin-bottom-8">Sécurité des connexions</h2>
        {erreur && <Alert>{erreur}</Alert>}
        {!erreur && !donnees && <Spinner />}
        {donnees && (
          <>
            <div className="stat-grid stat-grid--4">
              <div className="stat-card">
                <span>Échecs de connexion (7 jours)</span>
                <strong>{donnees.echecs_7_jours}</strong>
              </div>
            </div>

            <h3 className="u-margin-bottom-8">Derniers échecs</h3>
            {donnees.derniers_echecs.length === 0 ? (
              <p>Aucun échec récent.</p>
            ) : (
              <div className="table-wrapper">
                <table className="table">
                  <thead><tr><th>Date</th><th>Adresse IP</th><th>Détail</th></tr></thead>
                  <tbody>
                    {donnees.derniers_echecs.map((e, i) => (
                      <tr key={i}><td>{e.date}</td><td>{e.ip || '—'}</td><td>{e.detail}</td></tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}

            <h3 className="u-margin-bottom-8">Dernières connexions par compte</h3>
            {donnees.dernieres_connexions.length === 0 ? (
              <EmptyState title="Aucune connexion enregistrée" />
            ) : (
              <div className="table-wrapper">
                <table className="table">
                  <thead><tr><th>Compte</th><th>Rôle</th><th>Dernière connexion</th><th>Adresse IP</th></tr></thead>
                  <tbody>
                    {donnees.dernieres_connexions.map((c, i) => (
                      <tr key={i}><td>{c.nom}</td><td>{c.role}</td><td>{c.date}</td><td>{c.ip || '—'}</td></tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </>
        )}
      </div>
    </section>
  )
}
