import { useEffect, useState } from 'react'
import { etudiantsApi } from '../api/endpoints'
import Alert from './Alert'

/** Bandeau des élèves dont le dossier est incomplet (sans classe, sans date de naissance, sans parent). */
export default function DossiersIncomplets() {
  const [donnees, setDonnees] = useState(null)
  const [ouvert, setOuvert] = useState(false)

  useEffect(() => {
    etudiantsApi.dossiersIncomplets().then((res) => setDonnees(res.data)).catch(() => setDonnees(null))
  }, [])

  if (!donnees || donnees.nombre === 0) return null

  return (
    <Alert type="warning">
      <strong>{donnees.nombre} dossier(s) incomplet(s).</strong>{' '}
      <button type="button" className="btn btn--ghost btn--sm" onClick={() => setOuvert((o) => !o)}>
        {ouvert ? 'Masquer' : 'Voir la liste'}
      </button>
      {ouvert && (
        <ul className="u-margin-bottom-8">
          {donnees.dossiers.slice(0, 30).map((d) => (
            <li key={d.id}>{d.nom} ({d.matricule}) : {d.manques.join(', ')}</li>
          ))}
        </ul>
      )}
    </Alert>
  )
}
