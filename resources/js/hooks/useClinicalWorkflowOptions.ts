import { useMemo } from 'react';
import { usePage } from '@inertiajs/react';
import {
  CLINICAL_WORKFLOW_OPTIONS,
  ClinicalWorkflowOption,
  sortWorkflowOptionsByPriority,
} from '../utils/dischargeFormatter';

export function useClinicalWorkflowOptions(): ClinicalWorkflowOption[] {
  const { workflowPriorities } = usePage<{ workflowPriorities?: Record<string, number> }>().props;

  return useMemo(
    () => sortWorkflowOptionsByPriority(CLINICAL_WORKFLOW_OPTIONS, workflowPriorities),
    [workflowPriorities]
  );
}
