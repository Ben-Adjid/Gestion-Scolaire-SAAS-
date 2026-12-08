import { useState } from 'react'
import { absencesApi, telecharger } from '../api/endpoints'
import { useToast } from './Toast'
import { Field, Input } from './Field'

/** Télécharge la liste des absents et retards d'une journée au format CSV (ouvrable dans Excel). */
export default function ExportAbsencesJour() {
  const toast = useToast()
  const aujourdhui = new Date().toISOString().slice(0, 10)
  const [date, setDate] = useState(aujourdhui)
  const [envoi, setEnvoi] = useState(false)

  const exporter = async () => {
    setEnvoi(true)
    try {
      const res = await absencesApi.exportJour(date)
      telecharger(res.data, `absences-${date}.csv`)
    } catch (err) {
      toast.error(err.message)
    } finally {
      setEnvoi(false)
    }
  }

  return (
    <section className="card" aria-labelledby="export-absences-titre">
      <div className="card-body u-justify-content-between">
        <h2 id="export-absences-titre">Liste des absents du jour</h2>
        <div className="u-justify-content-between">
          <Field label="Date">
            <Input type="date" value={date} max={aujourdhui} onChange={(e) => setDate(e.target.value)} />
          </Field>
          <button type="button" className="btn btn--primary" onClick={exporter} disabled={envoi || !date}>
            {envoi ? 'Préparation…' : 'Télécharger le CSV'}
          </button>
        </div>
      </div>
    </section>
  )
}
