import { useCallback, useEffect, useState } from 'react'
import { pointagesApi } from '../api/endpoints'
import Spinner from '../components/Spinner'
import EmptyState from '../components/EmptyState'
import Alert from '../components/Alert'
import { Field, Input, Select } from '../components/Field'
import { useToast } from '../components/Toast'

function statutBadge(statut) {
  if (statut === 'a_l_heure') return { label: "À l'heure", cls: 'badge--success' }
  if (statut === 'retard') return { label: 'En retard', cls: 'badge--amber' }
  return { label: 'Absent', cls: 'badge--danger' }
}

function cellulePointage(p, manquant) {
  if (p) {
    const s = statutBadge(p.statut)
    return (
      <span className="u-display-flex u-align-items-center u-gap-8">
        <span className={`badge ${s.cls}`}>{s.label}</span>
        <span className="cell-muted">{p.heure.slice(0, 5)}</span>
        {p.manuel && <span className="badge badge--neutral">Corrigé</span>}
      </span>
    )
  }
  if (manquant) return <span className="badge badge--danger">Manquant</span>
  return <span className="muted">Pas encore</span>
}

// Correction par l'administration : un pointage oublié, avec motif (journalisé).
function FormulaireCorrection({ cours, type, date, onFait, onAnnule }) {
  const toast = useToast()
  const [statut, setStatut] = useState('a_l_heure')
  const [motif, setMotif] = useState('')
  const [envoi, setEnvoi] = useState(false)

  const envoyer = async (e) => {
    e.preventDefault()
    setEnvoi(true)
    try {
      const res = await pointagesApi.manuel({
        emploi_du_temps_id: cours.emploi_du_temps_id,
        date,
        type,
        statut,
        motif,
      })
      toast.success(res.data.message)
      onFait()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setEnvoi(false)
    }
  }

  return (
    <form onSubmit={envoyer} noValidate className="u-display-flex u-gap-8 u-align-items-center u-flex-wrap">
      <span className="cell-strong">{type === 'fin' ? 'Fin' : 'Début'} de cours</span>
      <Field label="Statut" htmlFor={`statut-${cours.emploi_du_temps_id}-${type}`}>
        <Select id={`statut-${cours.emploi_du_temps_id}-${type}`} value={statut} onChange={(e) => setStatut(e.target.value)}>
          <option value="a_l_heure">À l’heure</option>
          <option value="retard">En retard</option>
        </Select>
      </Field>
      <Field label="Motif" htmlFor={`motif-${cours.emploi_du_temps_id}-${type}`} required>
        <Input
          id={`motif-${cours.emploi_du_temps_id}-${type}`}
          value={motif}
          onChange={(e) => setMotif(e.target.value)}
          placeholder="Ex : oubli signalé par l’enseignant"
        />
      </Field>
      <button type="submit" className="btn btn--primary" disabled={envoi || motif.trim().length < 3}>
        {envoi ? 'Enregistrement…' : 'Enregistrer'}
      </button>
      <button type="button" className="btn btn--ghost" onClick={onAnnule} disabled={envoi}>
        Annuler
      </button>
    </form>
  )
}

function PointageParCours() {
  const [date, setDate] = useState(() => new Date().toISOString().slice(0, 10))
  const [cours, setCours] = useState(null)
  const [erreur, setErreur] = useState(null)
  const [correction, setCorrection] = useState(null) // { id, type }

  const charger = useCallback(async () => {
    try {
      const res = await pointagesApi.parCours({ date })
      setCours(res.data.cours)
      setErreur(null)
    } catch (err) {
      setErreur(err.message)
    }
  }, [date])

  useEffect(() => {
    charger()
  }, [charger])

  const apresCorrection = () => {
    setCorrection(null)
    charger()
  }

  return (
    <div className="card u-margin-bottom-16">
      <div className="card-header u-display-flex u-justify-content-between u-align-items-center u-flex-wrap u-gap-8">
        <h2>Pointage par cours</h2>
        <input
          type="date"
          className="input"
          value={date}
          max={new Date().toISOString().slice(0, 10)}
          onChange={(e) => setDate(e.target.value)}
          aria-label="Date du pointage"
        />
      </div>
      <div className="card-body">
        <p className="field-hint u-margin-bottom-12">
          Chaque cours a un pointage de début et un pointage de fin. Un pointage « Manquant » peut être corrigé avec un motif.
        </p>
        {erreur && <Alert>{erreur}</Alert>}
        {!cours ? (
          <div className="page-loader"><Spinner /></div>
        ) : cours.length === 0 ? (
          <EmptyState title="Aucun cours ce jour-là" description="Aucun cours n’est prévu à l’emploi du temps pour cette date." />
        ) : (
          <div className="table-wrapper">
            <table className="table">
              <thead>
                <tr>
                  <th>Enseignant</th>
                  <th>Classe</th>
                  <th>Matière</th>
                  <th>Début prévu</th>
                  <th>Pointage début</th>
                  <th>Fin prévue</th>
                  <th>Pointage fin</th>
                </tr>
              </thead>
              <tbody>
                {cours.map((c) => {
                  const cle = c.emploi_du_temps_id
                  return (
                    <tr key={cle}>
                      <td className="cell-strong">{c.enseignant ? `${c.enseignant.prenom} ${c.enseignant.nom}` : '—'}</td>
                      <td>{c.classe}</td>
                      <td>{c.matiere}</td>
                      <td className="cell-muted">{c.heure_debut}</td>
                      <td>
                        {cellulePointage(c.debut, c.debut_manquant)}
                        {!c.debut && c.debut_manquant && correction?.id !== cle && (
                          <button type="button" className="btn btn--ghost btn--sm u-margin-top-8" onClick={() => setCorrection({ id: cle, type: 'debut' })}>
                            Corriger
                          </button>
                        )}
                      </td>
                      <td className="cell-muted">{c.heure_fin}</td>
                      <td>
                        {cellulePointage(c.fin, c.fin_manquant)}
                        {!c.fin && c.fin_manquant && correction?.id !== cle && (
                          <button type="button" className="btn btn--ghost btn--sm u-margin-top-8" onClick={() => setCorrection({ id: cle, type: 'fin' })}>
                            Corriger
                          </button>
                        )}
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
            {correction && (
              <div className="card u-margin-top-12">
                <div className="card-body">
                  <FormulaireCorrection
                    cours={cours.find((c) => c.emploi_du_temps_id === correction.id)}
                    type={correction.type}
                    date={date}
                    onFait={apresCorrection}
                    onAnnule={() => setCorrection(null)}
                  />
                </div>
              </div>
            )}
          </div>
        )}
      </div>
    </div>
  )
}

export default function Pointages() {
  const [items, setItems] = useState([])
  const [stats, setStats] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)

  const fetchData = useCallback(async () => {
    try {
      const [listRes, statsRes] = await Promise.all([
        pointagesApi.list(),
        pointagesApi.stats(),
      ])
      setItems(listRes.data)
      setStats(statsRes.data)
      setError(null)
    } catch (err) {
      setError(err.message)
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    fetchData()
    const timer = setInterval(fetchData, 30000)
    return () => clearInterval(timer)
  }, [fetchData])

  return (
    <div>
      {error && <Alert>{error}</Alert>}

      {stats && (
        <div className="stat-grid stat-grid--4">
          <div className="stat-card stat-card--indigo">
            <div className="stat-body">
              <span className="stat-value">{stats.total}</span>
              <span className="stat-label">Enseignants</span>
            </div>
          </div>
          <div className="stat-card stat-card--green">
            <div className="stat-body">
              <span className="stat-value">{stats.pointes}</span>
              <span className="stat-label">Pointés</span>
            </div>
          </div>
          <div className="stat-card stat-card--amber">
            <div className="stat-body">
              <span className="stat-value">{stats.retards}</span>
              <span className="stat-label">En retard</span>
            </div>
          </div>
          <div className="stat-card stat-card--rose">
            <div className="stat-body">
              <span className="stat-value">{stats.absents}</span>
              <span className="stat-label">Absents</span>
            </div>
          </div>
        </div>
      )}

      <PointageParCours />

      <div className="card">
        <div className="card-header">
          <h2>Synthèse par enseignant</h2>
        </div>
        <div className="card-body">
          {loading ? (
            <div className="page-loader"><Spinner /></div>
          ) : items.length === 0 ? (
            <EmptyState title="Aucun enseignant" description="Aucun enseignant enregistré." />
          ) : (
            <div className="table-wrapper">
              <table className="table">
                <thead>
                  <tr>
                    <th>Enseignant</th>
                    <th>Spécialité</th>
                    <th>Code</th>
                    <th>Heure</th>
                    <th>Statut</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((item) => {
                    const s = statutBadge(item.statut)
                    return (
                      <tr key={item.enseignant.id}>
                        <td className="cell-strong">
                          {item.enseignant.prenom} {item.enseignant.nom}
                        </td>
                        <td>{item.enseignant.specialite || '—'}</td>
                        <td className="cell-muted">{item.enseignant.code_pointe}</td>
                        <td className="cell-muted">{item.heure || '—'}</td>
                        <td><span className={`badge ${s.cls}`}>{s.label}</span></td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </div>
    </div>
  )
}
