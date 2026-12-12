import { resolveRuleSet, type ResolvedRuleSet, type RuleSetInput } from '@fis-draw/draw-core'

interface Fixture { key: string; name: string; description?: string; definition: RuleSetInput }

// The same example rule sets the server loads (rule-sets:load-fixtures), built into the file.
const files = import.meta.glob<Fixture>('../../../../api/database/fixtures/rule-sets/*.json', { eager: true, import: 'default' })

export interface RuleSetChoice { key: string; name: string; description: string; ruleSet: ResolvedRuleSet }

export const RULE_SETS: RuleSetChoice[] = Object.values(files)
  .map((f) => ({ key: f.key, name: f.name, description: f.description ?? '', ruleSet: resolveRuleSet({ ...f.definition, name: f.name }) }))
  .sort((a, b) => a.name.localeCompare(b.name))
