// Game Mode API types (docs/game-module-architecture.md). The server is authoritative for every state here.
export type LevelState = 'locked' | 'available' | 'in_progress' | 'completed'
export type LockReason = 'not_published' | 'previous_incomplete' | null
export type MiniGameStatus = 'not_started' | 'in_progress' | 'completed' | 'skipped' | 'abandoned' | null

export type GameWorld = { id: number; grade: number; name: string; slug: string }
export type StaffWorld = GameWorld & { status: string; levelCount: number; publishedLevelCount: number }

export type EquippedItem = { id: number; code: string; assetKey: string; title: string }
export type Equipped = Partial<Record<string, EquippedItem>>

export type Character = {
  world: { id: number; grade: number; name: string }
  needsSetup: boolean
  basePresentation: 'female' | 'male' | null
  characterName: string | null
  equipped: Equipped
}

export type AvatarItem = {
  id: number; code: string; category: string; title: string; assetKey: string; priceCoins: number; starter: boolean; pro: boolean
  owned: boolean; equipped: boolean; compatible: boolean; compatibleWith: ('female' | 'male')[]
}
export type AvatarCatalogue = {
  basePresentation: 'female' | 'male' | null; coins: number; categories: string[]; optionalCategories: string[]; items: AvatarItem[]
}

export type GameDashboard = {
  world: GameWorld | null
  profile: {
    id: number; characterReady: boolean; characterName: string | null; basePresentation: 'female' | 'male' | null
    totalXp: number; coins: number; equipped: Equipped
  } | null
  levels: { published: number; total: number; completed: number; current: { id: number; number: number; title: string; state: LevelState } | null } | null
  recentAchievements?: { code: string; title: string; achievedAt: string }[]
}

export type Rewards = { xp: number; coins: number }
export type EarnedAchievement = { code: string; title: string; xp: number; coins: number }

export type AchievementsPage = {
  world: { id: number; grade: number; name: string }
  totalXp: number
  achievements: { code: string; title: string; criteria: { type: string; count?: number }; xp: number; coins: number; earned: boolean; achievedAt: string | null }[]
  xpHistory: { amount: number; type: string; createdAt: string }[]
  coins: { balance: number; earned: number; spent: number }
  items: { owned: number; purchased: number }
}

export type GameReport = {
  worlds: { id: number; grade: number; name: string }[]
  world: { id: number; grade: number; name: string } | null
  summary?: { students: number; started: number; publishedLevels: number; averageLevelsCompleted: number; quizAttempts: number; bonusCompleted: number; bonusSkipped: number }
  students?: ({ id: number; name: string; started: false } | {
    id: number; name: string; started: true; levelsCompleted: number; currentLevel: number | null; averageBest: number | null
    attempts: number; bonusCompleted: number; bonusSkipped: number; xp: number; lastActive: string | null
  })[]
  levels?: { id: number; number: number; title: string; attempts: number; passRate: number | null; averagePercentage: number | null; studentsCompleted: number }[]
  topics?: { title: string; answers: number; correctRate: number }[]
  hardestQuestions?: { questionId: number; prompt: string; topic: string | null; answers: number; correctRate: number }[]
}

export type MapNode = {
  id: number; number: number; title: string | null; questionCount: number | null
  state: LevelState; reason: LockReason; bestPercentage: number | null; miniGame: MiniGameStatus; status?: string
}
export type WorldMap = { world: GameWorld; nodes: MapNode[] }

export type LevelBriefing = {
  world: GameWorld
  level: {
    id: number; number: number; title: string; topicSummary: string | null; topics: string[]; objectives: string[]; objectivesEn?: string[]
    questionCount: number; estimatedMinutes: number; timeLimitMinutes?: number; passPercentage: number; xpReward: number
    maxAttempts: number | null; attemptsUsed: number; state: LevelState; reason: LockReason
    bestPercentage: number | null; miniGame: MiniGameStatus; canStart: boolean
  }
}

export type ManagedLevel = {
  id: number; number: number; title: string; topicSummary: string | null; questionCount: number; passPercentage: number
  xpReward: number; maxAttempts: number | null; status: string; poolSize: number; poolTarget: number; canPublish: boolean
  miniGame?: { id: number; title: string; bonusXp: number; bonusCoins: number } | null
  mappingStatus?: MappingStatus
}
export type ManagedWorld = {
  world: GameWorld & { curriculumVersion: string | null; status: string; publishedAt: string | null }
  levels: ManagedLevel[]
  miniGames?: { id: number; code: string; title: string; playable: boolean }[]
}

export type QuizQuestion = {
  id: number; displayOrder: number; type: 'choice' | 'number'; prompt: string; options: string[]; marks: number
  /** English text when the question was written bilingually; optionsEn[i] translates options[i]. */
  promptEn: string | null; optionsEn: string[]; format: QuestionFormat | null
  topicTitle: string | null; topicTitleEn: string | null; answer: string | null; isCorrect: boolean | null
}
export type QuizAttempt = {
  id: number; status: 'in_progress' | 'submitted'; attemptNumber: number; canSkip: false
  world: { id: number; grade: number; name: string }
  level: { id: number; number: number; title: string; passPercentage: number }
  questionCount: number; totalMarks: number; answeredCount: number; questions: QuizQuestion[]
  /** Seconds the quiz allows (600) and seconds left when the server answered; the server enforces the deadline. */
  timeLimitSeconds: number; secondsLeft: number; expiresAt: string
  result: null | {
    score: number; percentage: number; passed: boolean; levelCompleted: boolean; timedOut?: boolean
    topicFeedback: { topicId: number; title: string; titleEn: string | null; canRevise: boolean; correct: number; total: number }[]
    nextLevel: { id: number; number: number; state: LevelState } | null
    canRetry: boolean; miniGameAvailable: boolean; rewards: Rewards
  }
  newAchievements?: EarnedAchievement[]
}

export type MappingStatus = 'draft' | 'submitted' | 'approved' | 'changes_requested'
export type LevelCurriculum = {
  level: { id: number; number: number; title: string; status: string; questionCount: number }
  mapping: {
    curriculumVersion: string | null; textbookEdition: string | null; chapter: string | null; learningOutcomes: string[]
    status: MappingStatus; submittedBy: string | null; submittedAt: string | null; reviewedBy: string | null; reviewedAt: string | null; notes: string | null
  }
  checklist: {
    problems: string[]; poolSize: number; missingMetadata: number
    items: { code: 'version' | 'edition' | 'chapter' | 'outcomes' | 'pool' | 'metadata'; message: string; need?: number; have?: number; count?: number }[]
  }
  canReview: boolean
  signoffRequired: boolean
  history: { action: string; actor: string | null; at: string }[]
}
export type ImportResult = {
  valid: boolean; rows: number; errors: { line: number; message: string }[]
  preview: { line: number; topicTitle: string; type: string; prompt: string; answer: string; difficulty: number; learningOutcome: string }[]
  created: number[]; batch?: string
}

export type MappingQuestion = {
  id: number; prompt: string; type: string; marks: number; difficulty: number | null; learningOutcome: string | null; topicId: number; topicTitle: string
  active?: boolean; status?: string; eligible?: boolean
}
export type LevelMapping = {
  world: { id: number; grade: number; name: string }
  level: { id: number; number: number; title: string; status: string; questionCount: number; poolSize: number; poolTarget: number }
  topics: { id: number; title: string }[]
  mapped: MappingQuestion[]
  candidates: MappingQuestion[]
}

export type QuestionFormat = 'mcq' | 'true_false' | 'numeric'

/** Teacher authoring: grade → textbook lesson (level and chapter) → bilingual questions. */
export type AuthoringGrades = { grades: { grade: number; world: { id: number; name: string; status: string } | null }[] }

export type AuthoringChapter = { topicId: number; title: string; titleEn: string | null; chapterNumber: number | null; part: number | null }

export type AuthoringLessons = {
  world: { id: number; grade: number; name: string }
  topics: { id: number; title: string; titleEn: string | null; chapterNumber: number | null }[]
  levels: {
    id: number; number: number; title: string; titleEn: string | null; status: string
    questionCount: number; poolSize: number; drafts: number; chapters: AuthoringChapter[]
  }[]
}

export type AuthoredQuestion = {
  id: number; topicId: number; format: QuestionFormat; type: 'choice' | 'number'
  prompt: string; promptEn: string | null; options: string[]; optionsEn: string[]
  correct: number | null; answer: string; explanation: string | null; explanationEn: string | null
  difficulty: number | null; learningOutcome: string | null; status: string
  active: boolean; authorName: string | null; mine: boolean; eligible: boolean
}

export function idempotencyKey() {
  return typeof crypto !== 'undefined' && 'randomUUID' in crypto
    ? crypto.randomUUID()
    : `k${Date.now().toString(36)}${Math.random().toString(36).slice(2, 12)}`
}

export const GRADES = [6, 7, 8, 9, 10, 11] as const

/** Grades 6–8 get playful styling; 9–11 get the mature map treatment (report §5). */
export function isMatureGrade(grade: number) {
  return grade >= 9
}
