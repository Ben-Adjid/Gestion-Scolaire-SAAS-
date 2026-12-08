import { useEffect, useState } from 'react'
import { classesApi, etablissementApi } from '../api/endpoints'
import { Field, Input } from './Field'
import { useToast } from './Toast'

// Montant des frais d'inscription pour chaque niveau de l'école (6ème, Seconde…).
// Les niveaux proviennent des classes existantes ; à l'inscription, le montant du niveau est proposé automatiquement.
export default function FraisInscriptionNiveaux() {
  const toast = useToast()
  const [niveaux, setNiveaux] = useState([])
  const [montants, setMontants] = useState({})
  const [chargement, setChargement] = useState(true)
  const [enregistrement, setEnregistrement] = useState(false)

  useEffect(() => {
    Promise.all([classesApi.list({ per_page: 1000 }), etablissementApi.show()])
      .then(([resClasses, resEtab]) => {
        const liste = [...new Set(resClasses.data.data.map((c) => c.niveau).filter(Boolean))]
        setNiveaux(liste)
        setMontants(Object.fromEntries(Object.entries(resEtab.data.frais_inscription_niveaux || {}).map(([k, v]) => [k, String(v)])))
      })
      .catch((err) => toast.error(err.message))
      .finally(() => setChargement(false))
  }, [toast])

  const enregistrer = async () => {
    setEnregistrement(true)
    try {
      const valeurs = Object.fromEntries(niveaux.map((n) => [n, Number(montants[n]) || 0]))
      const res = await etablissementApi.fraisInscription(valeurs)
      toast.success(res.data.message)
    } catch (err) {
      toast.error(err.message)
    } finally {
      setEnregistrement(false)
    }
  }

  if (chargement) return null

  return (
    <div className="u-margin-top-8">
      <h3 className="form-titre-section">Frais d’inscription par niveau</h3>
      <p className="text-muted u-margin-top-0">
        Montant encaissé à l’inscription de chaque élève, selon son niveau. Laissez vide ou 0 pour un niveau sans frais.
      </p>
      {niveaux.length === 0 ? (
        <p className="text-muted">Créez d’abord des classes : leurs niveaux apparaîtront ici.</p>
      ) : (
        <>
          <div className="form-grid">
            {niveaux.map((niveau) => (
              <Field key={niveau} label={`${niveau} (FCFA)`} htmlFor={`frais-niveau-${niveau}`}>
                <Input
                  id={`frais-niveau-${niveau}`}
                  type="number"
                  min="0"
                  value={montants[niveau] ?? ''}
                  onChange={(e) => setMontants({ ...montants, [niveau]: e.target.value })}
                />
              </Field>
            ))}
          </div>
          <div className="form-actions">
            <button type="button" className="btn btn--ghost" disabled={enregistrement} onClick={enregistrer}>
              {enregistrement ? 'Enregistrement…' : 'Enregistrer les frais par niveau'}
            </button>
          </div>
        </>
      )}
    </div>
  )
}
