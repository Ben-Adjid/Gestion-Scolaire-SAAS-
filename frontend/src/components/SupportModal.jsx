import { useState } from 'react'
import { supportApi } from '../api/endpoints'
import { useAuth } from '../context/AuthContext'
import { useEtablissement } from '../context/EtablissementContext'
import Modal from './Modal'
import { Field, Input, Textarea } from './Field'
import { useToast } from './Toast'

// Bouton « Contacter le support » : demande envoyée à la plateforme, ou contact direct. Les parents écrivent à l'école.
export default function SupportModal({ open, onClose }) {
  const toast = useToast()
  const { user } = useAuth()
  const { etablissement } = useEtablissement()
  const [sujet, setSujet] = useState('')
  const [message, setMessage] = useState('')
  const [envoi, setEnvoi] = useState(false)

  const parent = user?.role === 'parent'

  const envoyer = async (e) => {
    e.preventDefault()
    setEnvoi(true)
    try {
      await supportApi.envoyer({ sujet, message })
      toast.success('Votre demande a été transmise à la plateforme.')
      setSujet('')
      setMessage('')
      onClose()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setEnvoi(false)
    }
  }

  // Contact direct de la plateforme (e-mail, WhatsApp), réglé dans frontend/.env.
  const emailSupport = (import.meta.env.VITE_SUPPORT_EMAIL || '').trim()
  const whatsappSupport = (import.meta.env.VITE_SUPPORT_WHATSAPP || '').replace(/\D/g, '')
  const contactDirect = !parent && Boolean(emailSupport || whatsappSupport)

  return (
    <Modal
      open={open}
      title="Contacter le support"
      onClose={onClose}
      footer={
        parent ? (
          <button type="button" className="btn btn--ghost" onClick={onClose}>Fermer</button>
        ) : (
          <>
            <button type="button" className="btn btn--ghost" onClick={onClose} disabled={envoi}>Annuler</button>
            <button type="submit" form="support-modal" className="btn btn--primary" disabled={envoi || !sujet.trim() || !message.trim()}>
              {envoi ? 'Envoi…' : 'Envoyer'}
            </button>
          </>
        )
      }
    >
      {contactDirect && (
        <div className="support-direct">
          <p className="form-section-aide">Contactez directement l’équipe de la plateforme :</p>
          <div className="support-direct-boutons">
            {emailSupport && (
              <a
                className="btn btn--ghost"
                href={`mailto:${emailSupport}?subject=${encodeURIComponent(`Support — ${etablissement?.nom || ''}`)}`}
              >
                Écrire un e-mail
              </a>
            )}
            {whatsappSupport && (
              <a
                className="btn btn--ghost"
                href={`https://wa.me/${whatsappSupport}?text=${encodeURIComponent(`Bonjour, je vous contacte depuis ${etablissement?.nom || 'notre établissement'}.`)}`}
                target="_blank"
                rel="noopener noreferrer"
              >
                Écrire sur WhatsApp
              </a>
            )}
          </div>
        </div>
      )}

      {parent ? (
        <p>Pour toute question, écrivez à l’administration de votre école depuis la page Échanges.</p>
      ) : (
        <form id="support-modal" onSubmit={envoyer}>
          <p className="form-section-aide">Décrivez votre besoin : notre équipe vous répond dans les meilleurs délais.</p>
          <Field label="Sujet" htmlFor="support-modal-sujet" required>
            <Input id="support-modal-sujet" value={sujet} maxLength={150} onChange={(e) => setSujet(e.target.value)} />
          </Field>
          <Field label="Message" htmlFor="support-modal-message" required>
            <Textarea id="support-modal-message" rows={4} value={message} maxLength={3000} onChange={(e) => setMessage(e.target.value)} />
          </Field>
        </form>
      )}
    </Modal>
  )
}
