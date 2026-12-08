import { useEffect, useState } from 'react'
import { fraisScolairesApi } from '../api/endpoints'
import Spinner from './Spinner'
import Alert from './Alert'
import { useToast } from './Toast'
import { formatMontant } from '../utils/pays'
import { formatDate } from '../utils/format'

/**
 * Rapprochement des encaissements avec les frais dus. Les administrateurs peuvent aussi relancer
 * les parents des frais en retard.
 */
export default function RapprochementFrais({ peutRelancer = false, annee = '' }) {
  const toast = useToast()
  const [donnees, setDonnees] = useState(null)
  const [chargement, setChargement] = useState(true)
  const [erreur, setErreur] = useState(null)
  const [confirmation, setConfirmation] = useState(false)
  const [envoi, setEnvoi] = useState(false)

  const [version, setVersion] = useState(0)

  // Une réponse obsolète (autre année, ou requête lancée avant le choix de l'année) ne doit jamais écraser la bonne.
  useEffect(() => {
    let annule = false
    setChargement(true)
    fraisScolairesApi.rapprochement(annee ? { annee_scolaire: annee } : {})
      .then((res) => { if (!annule) setDonnees(res.data) })
      .catch((err) => { if (!annule) setErreur(err.message) })
      .finally(() => { if (!annule) setChargement(false) })
    return () => { annule = true }
  }, [annee, version])

  const relancer = async () => {
    setEnvoi(true)
    try {
      const res = await fraisScolairesApi.relancerRetards()
      toast.success(res.data.message)
      setConfirmation(false)
      setVersion((v) => v + 1)
    } catch (err) {
      toast.error(err.message)
    } finally {
      setEnvoi(false)
    }
  }

  if (chargement) return <div className="card"><div className="card-body"><Spinner /></div></div>
  if (erreur) return <Alert>{erreur}</Alert>
  if (!donnees) return null

  const { totaux, par_mode: parMode, en_retard: retard, incoherences } = donnees

  return (
    <section className="card" aria-labelledby="rapprochement-titre">
      <div className="card-body">
        <h2 id="rapprochement-titre" className="u-margin-bottom-8">Rapprochement des paiements</h2>

        <div className="stat-grid stat-grid--4">
          <div className="stat-card"><span>Montant attendu</span><strong>{formatMontant(totaux.attendu)}</strong></div>
          <div className="stat-card"><span>Encaissé</span><strong>{formatMontant(totaux.encaisse)}</strong></div>
          <div className="stat-card"><span>Reste à encaisser</span><strong>{formatMontant(totaux.reste)}</strong></div>
          <div className="stat-card"><span>Frais en retard</span><strong>{retard.nombre} ({formatMontant(retard.montant)})</strong></div>
        </div>

        <h3 className="u-margin-bottom-8">Encaissements par mode</h3>
        {parMode.length === 0 ? (
          <p>Aucun paiement encaissé.</p>
        ) : (
          <div className="table-wrapper">
            <table className="table">
              <thead><tr><th>Mode</th><th>Nombre</th><th>Total</th></tr></thead>
              <tbody>
                {parMode.map((m) => (
                  <tr key={m.mode}><td>{m.mode}</td><td>{m.nombre}</td><td>{formatMontant(m.total)}</td></tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        <h3 className="u-margin-bottom-8">Frais en retard</h3>
        {retard.lignes.length === 0 ? (
          <p>Aucun frais en retard.</p>
        ) : (
          <div className="table-wrapper">
            <table className="table">
              <thead><tr><th>Élève</th><th>Frais</th><th>Échéance</th><th>Reste</th></tr></thead>
              <tbody>
                {retard.lignes.slice(0, 20).map((l) => (
                  <tr key={l.frais_id}>
                    <td>{l.eleve}</td>
                    <td>{l.libelle}</td>
                    <td>{l.echeance ? formatDate(l.echeance) : '—'}</td>
                    <td>{formatMontant(l.reste)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        {incoherences.length > 0 && (
          <Alert type="warning">
            {incoherences.length} frais ont un statut qui ne correspond pas aux paiements enregistrés. Vérifiez-les dans la liste des frais.
          </Alert>
        )}

        {peutRelancer && retard.nombre > 0 && (
          <div className="u-margin-bottom-8">
            {!confirmation ? (
              <button type="button" className="btn btn--primary" onClick={() => setConfirmation(true)}>
                Relancer les parents des frais en retard
              </button>
            ) : (
              <div>
                <p>Un e-mail ou un message WhatsApp sera envoyé aux parents de {retard.nombre} élève(s). Les parents déjà relancés ce mois-ci ne reçoivent rien de plus.</p>
                <button type="button" className="btn btn--primary" onClick={relancer} disabled={envoi}>
                  {envoi ? 'Envoi…' : 'Confirmer les relances'}
                </button>{' '}
                <button type="button" className="btn btn--ghost" onClick={() => setConfirmation(false)} disabled={envoi}>
                  Annuler
                </button>
              </div>
            )}
          </div>
        )}
      </div>
    </section>
  )
}
