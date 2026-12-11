export interface QuickIcd10Entry {
  code: string;
  description: string;
}

export const COMMON_ICD10_QUICK_LIST: QuickIcd10Entry[] = [
  { code: 'O80', description: 'Encounter for full-term uncomplicated delivery' },
  { code: 'O82', description: 'Encounter for cesarean delivery without indication' },
  { code: 'O84.2', description: 'Multiple delivery, all by cesarean section' },
  { code: 'O34.211', description: 'Maternal care for low transverse scar from previous cesarean delivery' },
  { code: 'O42.90', description: 'Premature rupture of membranes, unspecified' },
  { code: 'O63.0', description: 'Prolonged first stage of labor' },
  { code: 'O70.0', description: 'First degree perineal laceration during delivery' },
  { code: 'N20.0', description: 'Calculus of kidney' },
  { code: 'N20.1', description: 'Calculus of ureter' },
  { code: 'N20.2', description: 'Calculus of kidney with calculus of ureter' },
  { code: 'N40.1', description: 'Benign prostatic hyperplasia with lower urinary tract symptoms' },
  { code: 'N35.9', description: 'Urethral stricture, unspecified' },
  { code: 'N43.3', description: 'Hydrocele, unspecified' },
  { code: 'K35.80', description: 'Unspecified acute appendicitis' },
  { code: 'K40.90', description: 'Unilateral inguinal hernia, without obstruction or gangrene' },
  { code: 'K42.9', description: 'Umbilical hernia without obstruction or gangrene' },
  { code: 'K80.00', description: 'Calculus of gallbladder with acute cholecystitis' },
  { code: 'K80.20', description: 'Calculus of gallbladder without cholecystitis' },
  { code: 'K64.9', description: 'Unspecified hemorrhoids' },
  { code: 'K60.2', description: 'Anal fissure, unspecified' },
  { code: 'K60.3', description: 'Anal fistula' },
  { code: 'D25.9', description: 'Leiomyoma of uterus, unspecified' },
  { code: 'N80.0', description: 'Endometriosis of uterus' },
  { code: 'N83.20', description: 'Unspecified ovarian cyst' },
  { code: 'N92.0', description: 'Excessive and frequent menstruation with regular cycle' },
  { code: 'N81.4', description: 'Uterovaginal prolapse, unspecified' },
  { code: 'Z30.2', description: 'Encounter for sterilization' },
  { code: 'N39.0', description: 'Urinary tract infection, site not specified' },
  { code: 'E11.9', description: 'Type 2 diabetes mellitus without complications' },
  { code: 'I10', description: 'Essential (primary) hypertension' },
];
