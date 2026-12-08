import { useEffect, useState } from 'react'
import { notesApi } from '../api/endpoints'
import Spinner from './Spinner'
import Alert from './Alert'
import EmptyState from './EmptyState'
import { Field, Select } from './Field'

/** Moyenne et taux de réussite (≥ 10) par classe et par matière, à partir des notes validées. */
export default function SyntheseNotes() {
  const [trimestre, setTrimestre] = useState('')
  const [lignes, setLignes] = useState(null)
  const [erreur, setErreur] = useState(null)

  useEffect(() => {
    let annule = false
    setLignes(null)
    notesApi.synthese(trimestre ? { trimestre } : {})
      .then((res) => { if (!annule) setLignes(res.data) })
      .catch((err) => { if (!annule) setErreur(err.message) })
    return () => { annule = true }
  }, [trimestre])

  return (
    <section className="card" aria-labelledby="synthese-notes-titre">
      <div className="card-body">
        <div className="u-justify-content-between">
          <h2 id="synthese-notes-titre">Synthèse des notes validées</h2>
          <Field label="Trimestre">
            <Select value={trimestre} onChange={(e) => setTrimestre(e.target.value)}>
              <option value="">Toute l’année</option>
              <option value="1">Trimestre 1</option>
              <option value="2">Trimestre 2</option>
              <option value="3">Trimestre 3</option>
            </Select>
          </Field>
        </div>

        {erreur && <Alert>{erreur}</Alert>}
        {!erreur && !lignes && <Spinner />}
        {lignes && lignes.length === 0 && (
          <EmptyState title="Aucune note validée" description="Les moyennes apparaissent dès que des notes sont validées." />
        )}
        {lignes && lignes.length > 0 && (
          <div className="table-wrapper">
            <table className="table">
              <thead>
                <tr><th>Classe</th><th>Matière</th><th>Notes</th><th>Moyenne</th><th>Réussite (≥ 10)</th></tr>
              </thead>
              <tbody>
                {lignes.map((l) => (
                  <tr key={`${l.classe_id}-${l.matiere_id}`}>
                    <td>{l.classe}</td>
                    <td>{l.matiere}</td>
                    <td>{l.nombre_notes}</td>
                    <td>{l.moyenne !== null ? `${l.moyenne.toFixed(2)} / 20` : '—'}</td>
                    <td>{l.taux_reussite !== null ? `${l.taux_reussite} %` : '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </section>
  )
}
