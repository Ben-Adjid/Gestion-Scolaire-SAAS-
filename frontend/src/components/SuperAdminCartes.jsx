import { useEffect, useState } from 'react'
import { supportPlateformeApi } from '../api/endpoints'
import { Field, Select, Textarea } from './Field'
import { useToast } from './Toast'

const STATUTS = [
  { value: 'ouverte', label: 'Ouverte' },
  { value: 'en_cours', label: 'En cours' },
  { value: 'resolue', label: 'Résolue' },
]

// Demandes d'aide envoyées par les écoles à la plateforme, avec le suivi et la réponse.
export function SupportPlateformeCard() {
  const toast = useToast()
  const [demandes, setDemandes] = useState([])
  const [brouillons, setBrouillons] = useState({})

  const charger = () => supportPlateformeApi.liste().then((res) => setDemandes(res.data))

  useEffect(() => {
    charger()
  }, [])

  const repondre = async (demande) => {
    const brouillon = brouillons[demande.id] || {}
    try {
      await supportPlateformeApi.repondre(demande.id, {
        statut: brouillon.statut || demande.statut,
        reponse: brouillon.reponse ?? demande.reponse,
      })
      toast.success('Demande mise à jour.')
      charger()
    } catch (err) {
      toast.error(err.message)
    }
  }

  return (
    <section className="card u-margin-bottom-16">
      <div className="card-header"><h2>Support</h2></div>
      <div className="card-body">
        {demandes.length === 0 && <p className="muted">Aucune demande de support.</p>}
        {demandes.map((d) => {
          const brouillon = brouillons[d.id] || {}
          return (
            <article key={d.id} className="support-demande">
              <header>
                <strong>{d.etablissement?.nom} — {d.sujet}</strong>
                <span className="muted">{d.auteur?.name}</span>
              </header>
              <p>{d.message}</p>
              <div className="form-grille">
                <Field label="Statut" htmlFor={`statut-${d.id}`}>
                  <Select
                    id={`statut-${d.id}`}
                    value={brouillon.statut || d.statut}
                    onChange={(e) => setBrouillons({ ...brouillons, [d.id]: { ...brouillon, statut: e.target.value } })}
                  >
                    {STATUTS.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
                  </Select>
                </Field>
                <Field label="Réponse" htmlFor={`reponse-${d.id}`}>
                  <Textarea
                    id={`reponse-${d.id}`}
                    rows={2}
                    value={brouillon.reponse ?? d.reponse ?? ''}
                    onChange={(e) => setBrouillons({ ...brouillons, [d.id]: { ...brouillon, reponse: e.target.value } })}
                  />
                </Field>
              </div>
              <div className="form-actions">
                <button type="button" className="btn btn--primary btn--sm" onClick={() => repondre(d)}>Enregistrer</button>
              </div>
            </article>
          )
        })}
      </div>
    </section>
  )
}
