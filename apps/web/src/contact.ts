/** The teacher's contact number (Sri Lanka). WhatsApp links need the international form without "+". */
export const TEACHER_PHONE = '0779011752'
export const TEACHER_PHONE_DISPLAY = '077 901 1752'
export const TEACHER_PHONE_INTL = '94779011752'

/** A wa.me link that opens a WhatsApp chat with the teacher, with a message ready to send. */
export function whatsappLink(message: string) {
  return `https://wa.me/${TEACHER_PHONE_INTL}?text=${encodeURIComponent(message)}`
}
