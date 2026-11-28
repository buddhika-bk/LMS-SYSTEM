import { createContext, useContext, useEffect, useState, type ReactNode } from 'react'

export type Locale = 'si' | 'en'
export type Theme = 'light' | 'dark'
export type Translate = (sinhala: string, english: string) => string

type InterfacePreferences = {
  locale: Locale
  theme: Theme
  t: Translate
  setLocale: (locale: Locale) => void
  setTheme: (theme: Theme) => void
}

const LanguageContext = createContext<InterfacePreferences | null>(null)

function load(key: string) {
  try { return window.localStorage.getItem(key) }
  catch { return null }
}

function remember(key: string, value: string) {
  try { window.localStorage.setItem(key, value) }
  catch { /* The interface still works when browser storage is unavailable. */ }
}

export function LanguageProvider({ children }: { children: ReactNode }) {
  const [locale, setLocale] = useState<Locale>(() => load('ganitha.locale') === 'en' ? 'en' : 'si')
  const [theme, setTheme] = useState<Theme>(() => load('ganitha.theme') === 'dark' ? 'dark' : 'light')
  useEffect(() => {
    document.documentElement.lang = locale
    document.title = locale === 'en' ? 'Ganitha Mithura' : 'ගණිත මිතුරා · Ganitha Mithura'
    remember('ganitha.locale', locale)
  }, [locale])
  useEffect(() => {
    document.documentElement.dataset.theme = theme
    remember('ganitha.theme', theme)
  }, [theme])
  const t: Translate = (sinhala, english) => locale === 'en' ? english : sinhala
  return <LanguageContext.Provider value={{ locale, theme, t, setLocale, setTheme }}>
    {children}
  </LanguageContext.Provider>
}

export function useLanguage() {
  const context = useContext(LanguageContext)
  if (!context) throw new Error('LanguageProvider is required')
  return context
}
