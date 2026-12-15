/**
 * Where the mathsfirst.lk Android app can be downloaded. Set these in apps/web/.env (or the build environment):
 *   VITE_PLAY_STORE_URL=https://play.google.com/store/apps/details?id=<your package id>
 *   VITE_APK_URL=/downloads/mathsfirst.apk   (or any https link to the .apk file)
 * Until the Play Store link is set, the home page shows the Google Play button as "Coming soon".
 * The default APK path serves apps/web/public/downloads/mathsfirst.apk, so placing the file there is enough.
 */
export const PLAY_STORE_URL: string = import.meta.env.VITE_PLAY_STORE_URL || ''
export const APK_URL: string = import.meta.env.VITE_APK_URL || '/downloads/mathsfirst.apk'
