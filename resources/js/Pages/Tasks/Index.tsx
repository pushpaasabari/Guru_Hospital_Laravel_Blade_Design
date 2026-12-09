import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate, formatDateTime } from '../../utils/dateFormatter';

interface TaskItem {
  id: number;
  title: string;
  description?: string | null;
  category: string;
  priority: 'low' | 'medium' | 'high' | 'urgent';
  status: 'todo' | 'in_progress' | 'done';
  due_date?: string | null;
  due_time?: string | null;
  is_overdue: boolean;
  is_due_today: boolean;
  completed_at?: string | null;
  created_at?: string | null;
}

interface Props {
  tasks: TaskItem[];
  counts: {
    total: number;
    todo: number;
    in_progress: number;
    done: number;
    overdue: number;
    due_today: number;
  };
  filters: {
    status: string;
    priority: string;
    category: string;
    search: string;
  };
  categories: string[];
  priorities: string[];
  statuses: string[];
}

const PRIORITY_META: Record<string, { label: string; badgeClass: string }> = {
  urgent: { label: 'Urgent', badgeClass: 'bg-danger-subtle text-danger border-danger-subtle' },
  high: { label: 'High', badgeClass: 'bg-warning-subtle text-warning-emphasis border-warning-subtle' },
  medium: { label: 'Medium', badgeClass: 'bg-primary-subtle text-primary border-primary-subtle' },
  low: { label: 'Low', badgeClass: 'bg-secondary-subtle text-secondary border-secondary-subtle' },
};

const STATUS_META: Record<string, { label: string; badgeClass: string; icon: string }> = {
  todo: { label: 'To Do', badgeClass: 'bg-light text-dark border', icon: 'bi-circle' },
  in_progress: { label: 'In Progress', badgeClass: 'bg-info-subtle text-info-emphasis border-info-subtle', icon: 'bi-hourglass-split' },
  done: { label: 'Completed', badgeClass: 'bg-success-subtle text-success border-success-subtle', icon: 'bi-check-circle-fill' },
};

export default function Index({
  tasks,
  counts,
  filters,
  categories,
}: Props) {
  const [search, setSearch] = useState(filters.search || '');
  const [priority, setPriority] = useState(filters.priority || 'all');
  const [category, setCategory] = useState(filters.category || 'all');
  const [statusTab, setStatusTab] = useState(filters.status || 'all');

  const [quickTitle, setQuickTitle] = useState('');
  const [quickPriority, setQuickPriority] = useState<'low' | 'medium' | 'high' | 'urgent'>('medium');
  const [quickDueDate, setQuickDueDate] = useState('');
  const [quickSubmitting, setQuickSubmitting] = useState(false);

  const [showTaskModal, setShowTaskModal] = useState(false);
  const [editingTask, setEditingTask] = useState<TaskItem | null>(null);
  const [deletingTask, setDeletingTask] = useState<TaskItem | null>(null);

  const taskForm = useForm({
    title: '',
    description: '',
    category: categories[0] || 'General',
    priority: 'medium' as 'low' | 'medium' | 'high' | 'urgent',
    status: 'todo' as 'todo' | 'in_progress' | 'done',
    due_date: '',
    due_time: '',
  });

  const navigateFilters = (overrides: Partial<typeof filters> = {}) => {
    const next = {
      status: overrides.status ?? statusTab,
      priority: overrides.priority ?? priority,
      category: overrides.category ?? category,
      search: overrides.search ?? search,
    };

    const query: Record<string, string> = {};
    if (next.status && next.status !== 'all') query.status = next.status;
    if (next.priority && next.priority !== 'all') query.priority = next.priority;
    if (next.category && next.category !== 'all') query.category = next.category;
    if (next.search && next.search.trim() !== '') query.search = next.search.trim();

    router.get('/tasks', query, { preserveState: true, preserveScroll: true });
  };

  const handleQuickAdd = (e: React.FormEvent) => {
    e.preventDefault();
    if (!quickTitle.trim() || quickSubmitting) return;
    setQuickSubmitting(true);
    router.post(
      '/tasks',
      {
        title: quickTitle.trim(),
        category: 'General',
        priority: quickPriority,
        status: 'todo',
        due_date: quickDueDate || null,
      },
      {
        preserveScroll: true,
        onSuccess: () => {
          setQuickTitle('');
          setQuickDueDate('');
          setQuickPriority('medium');
        },
        onFinish: () => setQuickSubmitting(false),
      }
    );
  };

  const openCreateModal = () => {
    setEditingTask(null);
    taskForm.setData({
      title: '',
      description: '',
      category: 'General',
      priority: 'medium',
      status: 'todo',
      due_date: '',
      due_time: '',
    });
    taskForm.clearErrors();
    setShowTaskModal(true);
  };

  const openEditModal = (task: TaskItem) => {
    setEditingTask(task);
    taskForm.setData({
      title: task.title,
      description: task.description || '',
      category: task.category || 'General',
      priority: task.priority,
      status: task.status,
      due_date: task.due_date || '',
      due_time: task.due_time || '',
    });
    taskForm.clearErrors();
    setShowTaskModal(true);
  };

  const submitTaskModal = (e: React.FormEvent) => {
    e.preventDefault();
    if (editingTask) {
      taskForm.put(`/tasks/${editingTask.id}`, {
        preserveScroll: true,
        onSuccess: () => {
          setShowTaskModal(false);
          setEditingTask(null);
        },
      });
    } else {
      taskForm.post('/tasks', {
        preserveScroll: true,
        onSuccess: () => {
          setShowTaskModal(false);
          taskForm.reset();
        },
      });
    }
  };

  const handleCycleStatus = (task: TaskItem) => {
    const nextStatus = task.status === 'todo' ? 'in_progress' : task.status === 'in_progress' ? 'done' : 'todo';
    router.patch(`/tasks/${task.id}/status`, { status: nextStatus }, { preserveScroll: true });
  };

  const handleStatusChange = (task: TaskItem, nextStatus: 'todo' | 'in_progress' | 'done') => {
    if (task.status === nextStatus) return;
    router.patch(`/tasks/${task.id}/status`, { status: nextStatus }, { preserveScroll: true });
  };

  const confirmDeleteTask = () => {
    if (!deletingTask) return;
    router.delete(`/tasks/${deletingTask.id}`, {
      preserveScroll: true,
      onSuccess: () => setDeletingTask(null),
    });
  };

  return (
    <AppLayout>
      <Head title="Personal Task Management" />

      <div className="d-flex flex-column gap-3">
        {/* Page Header */}
        <div className="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
          <div>
            <h1 className="h4 fw-bold text-dark mb-1">Personal Task Management</h1>
            <p className="text-muted small mb-0">
              Private personal workspace for daily clinical tasks, follow-ups, and reminders. Only visible to you.
            </p>
          </div>
          <div className="d-flex align-items-center gap-2">
            <button type="button" className="btn btn-dark btn-sm px-3 fw-semibold" onClick={openCreateModal}>
              <i className="bi bi-plus-lg me-1"></i> New Detailed Task
            </button>
          </div>
        </div>

        {/* KPI Cards */}
        <div className="row g-2 g-md-3">
          <div className="col-6 col-md-4 col-xl">
            <button
              type="button"
              onClick={() => {
                setStatusTab('all');
                navigateFilters({ status: 'all' });
              }}
              className={`w-100 text-start p-3 bg-white rounded-3 border shadow-sm h-100 ${statusTab === 'all' ? 'border-dark' : ''}`}
            >
              <div className="text-muted small fw-semibold text-uppercase">All Tasks</div>
              <div className="fs-4 fw-bold text-dark mt-1">{counts.total}</div>
              <div className="text-muted" style={{ fontSize: '0.75rem' }}>{counts.due_today} due today</div>
            </button>
          </div>
          <div className="col-6 col-md-4 col-xl">
            <button
              type="button"
              onClick={() => {
                setStatusTab('todo');
                navigateFilters({ status: 'todo' });
              }}
              className={`w-100 text-start p-3 bg-white rounded-3 border shadow-sm h-100 ${statusTab === 'todo' ? 'border-dark' : ''}`}
            >
              <div className="text-muted small fw-semibold text-uppercase">To Do</div>
              <div className="fs-4 fw-bold text-dark mt-1">{counts.todo}</div>
              <div className="text-muted" style={{ fontSize: '0.75rem' }}>Pending start</div>
            </button>
          </div>
          <div className="col-6 col-md-4 col-xl">
            <button
              type="button"
              onClick={() => {
                setStatusTab('in_progress');
                navigateFilters({ status: 'in_progress' });
              }}
              className={`w-100 text-start p-3 bg-white rounded-3 border shadow-sm h-100 ${statusTab === 'in_progress' ? 'border-info' : ''}`}
            >
              <div className="text-info-emphasis small fw-semibold text-uppercase">In Progress</div>
              <div className="fs-4 fw-bold text-info-emphasis mt-1">{counts.in_progress}</div>
              <div className="text-muted" style={{ fontSize: '0.75rem' }}>Active work</div>
            </button>
          </div>
          <div className="col-6 col-md-6 col-xl">
            <button
              type="button"
              onClick={() => {
                setStatusTab('overdue');
                navigateFilters({ status: 'overdue' });
              }}
              className={`w-100 text-start p-3 bg-white rounded-3 border shadow-sm h-100 ${statusTab === 'overdue' ? 'border-danger' : ''}`}
            >
              <div className="text-danger small fw-semibold text-uppercase">Overdue</div>
              <div className="fs-4 fw-bold text-danger mt-1">{counts.overdue}</div>
              <div className="text-muted" style={{ fontSize: '0.75rem' }}>Past due date</div>
            </button>
          </div>
          <div className="col-12 col-md-6 col-xl">
            <button
              type="button"
              onClick={() => {
                setStatusTab('done');
                navigateFilters({ status: 'done' });
              }}
              className={`w-100 text-start p-3 bg-white rounded-3 border shadow-sm h-100 ${statusTab === 'done' ? 'border-success' : ''}`}
            >
              <div className="text-success small fw-semibold text-uppercase">Completed</div>
              <div className="fs-4 fw-bold text-success mt-1">{counts.done}</div>
              <div className="text-muted" style={{ fontSize: '0.75rem' }}>Finished items</div>
            </button>
          </div>
        </div>

        {/* Quick Add Bar */}
        <form onSubmit={handleQuickAdd} className="bg-white rounded-3 border shadow-sm p-3">
          <div className="row g-2 align-items-center">
            <div className="col-12 col-md">
              <div className="input-group input-group-sm">
                <span className="input-group-text bg-light border-end-0 text-muted">
                  <i className="bi bi-plus-circle"></i>
                </span>
                <input
                  type="text"
                  className="form-control border-start-0"
                  placeholder="Quick add a task (e.g., Verify MRD discharge signatures)..."
                  value={quickTitle}
                  onChange={(e) => setQuickTitle(e.target.value)}
                  maxLength={200}
                />
              </div>
            </div>
            <div className="col-6 col-md-auto">
              <select
                className="form-select form-select-sm"
                value={quickPriority}
                onChange={(e) => setQuickPriority(e.target.value as 'low' | 'medium' | 'high' | 'urgent')}
                aria-label="Quick task priority"
              >
                <option value="low">Low</option>
                <option value="medium">Medium</option>
                <option value="high">High</option>
                <option value="urgent">Urgent</option>
              </select>
            </div>
            <div className="col-6 col-md-auto">
              <input
                type="date"
                className="form-control form-control-sm"
                value={quickDueDate}
                onChange={(e) => setQuickDueDate(e.target.value)}
                aria-label="Quick task due date"
              />
            </div>
            <div className="col-12 col-md-auto">
              <button
                type="submit"
                className="btn btn-primary btn-sm w-100 px-3 fw-semibold"
                disabled={!quickTitle.trim() || quickSubmitting}
              >
                {quickSubmitting ? 'Adding...' : 'Quick Add'}
              </button>
            </div>
          </div>
        </form>

        {/* Filter Toolbar */}
        <div className="bg-white rounded-3 border shadow-sm p-3">
          <div className="d-flex flex-column flex-xl-row gap-2 justify-content-between align-items-xl-center">
            <div className="d-flex flex-wrap gap-1">
              {[
                { key: 'all', label: `All (${counts.total})` },
                { key: 'todo', label: `To Do (${counts.todo})` },
                { key: 'in_progress', label: `In Progress (${counts.in_progress})` },
                { key: 'overdue', label: `Overdue (${counts.overdue})` },
                { key: 'done', label: `Done (${counts.done})` },
              ].map((tab) => (
                <button
                  key={tab.key}
                  type="button"
                  onClick={() => {
                    setStatusTab(tab.key);
                    navigateFilters({ status: tab.key });
                  }}
                  className={`btn btn-sm ${statusTab === tab.key ? 'btn-dark fw-semibold' : 'btn-outline-secondary'}`}
                >
                  {tab.label}
                </button>
              ))}
            </div>

            <div className="d-flex flex-wrap gap-2 align-items-center">
              <select
                className="form-select form-select-sm"
                style={{ width: 'auto', minWidth: '132px' }}
                value={priority}
                onChange={(e) => {
                  setPriority(e.target.value);
                  navigateFilters({ priority: e.target.value });
                }}
                aria-label="Filter by priority"
              >
                <option value="all">All Priorities</option>
                <option value="urgent">Urgent</option>
                <option value="high">High</option>
                <option value="medium">Medium</option>
                <option value="low">Low</option>
              </select>

              <select
                className="form-select form-select-sm"
                style={{ width: 'auto', minWidth: '140px' }}
                value={category}
                onChange={(e) => {
                  setCategory(e.target.value);
                  navigateFilters({ category: e.target.value });
                }}
                aria-label="Filter by category"
              >
                <option value="all">All Categories</option>
                {categories.map((cat) => (
                  <option key={cat} value={cat}>{cat}</option>
                ))}
              </select>

              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  navigateFilters({ search });
                }}
                className="d-flex gap-1 flex-grow-1 flex-sm-grow-0"
              >
                <input
                  type="search"
                  className="form-control form-control-sm"
                  style={{ minWidth: '190px' }}
                  placeholder="Search tasks..."
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                />
                <button type="submit" className="btn btn-outline-dark btn-sm px-3">
                  Go
                </button>
              </form>
            </div>
          </div>
        </div>

        {/* Task List */}
        <div className="bg-white rounded-3 border shadow-sm overflow-hidden">
          {tasks.length === 0 ? (
            <div className="p-5 text-center text-muted">
              <i className="bi bi-check2-square fs-1 d-block mb-2 opacity-50"></i>
              <div className="fw-semibold text-dark mb-1">No matching tasks found</div>
              <div className="small mb-3">Add a quick task above or create a detailed task with notes and due dates.</div>
              <button type="button" className="btn btn-outline-dark btn-sm" onClick={openCreateModal}>
                + Create Personal Task
              </button>
            </div>
          ) : (
            <div className="divide-y">
              {tasks.map((task) => {
                const pMeta = PRIORITY_META[task.priority] ?? PRIORITY_META.medium;
                const sMeta = STATUS_META[task.status] ?? STATUS_META.todo;
                const isDone = task.status === 'done';

                return (
                  <div
                    key={task.id}
                    className={`p-3 border-bottom d-flex flex-column flex-md-row align-items-md-start justify-content-between gap-3 ${isDone ? 'bg-light bg-opacity-50' : ''}`}
                  >
                    <div className="d-flex align-items-start gap-3 flex-grow-1 min-w-0">
                      <button
                        type="button"
                        onClick={() => handleCycleStatus(task)}
                        className={`btn btn-sm p-0 border-0 flex-shrink-0 mt-1 ${isDone ? 'text-success' : task.status === 'in_progress' ? 'text-info-emphasis' : 'text-secondary'}`}
                        title="Cycle task status"
                        aria-label={`Toggle status for ${task.title}`}
                      >
                        <i className={`bi ${sMeta.icon} fs-5`}></i>
                      </button>

                      <div className="min-w-0 flex-grow-1">
                        <div className="d-flex flex-wrap align-items-center gap-2 mb-1">
                          <span className={`fw-semibold ${isDone ? 'text-decoration-line-through text-muted' : 'text-dark'}`}>
                            {task.title}
                          </span>
                          <span className={`badge border fw-semibold ${pMeta.badgeClass}`}>
                            {pMeta.label}
                          </span>
                          <span className="badge bg-light text-dark border">
                            {task.category}
                          </span>
                          {task.is_overdue && (
                            <span className="badge bg-danger text-white">Overdue</span>
                          )}
                          {task.is_due_today && (
                            <span className="badge bg-warning text-dark">Due Today</span>
                          )}
                        </div>

                        {task.description && (
                          <p className="text-muted small mb-2" style={{ whiteSpace: 'pre-line' }}>
                            {task.description}
                          </p>
                        )}

                        <div className="d-flex flex-wrap align-items-center gap-3 text-muted" style={{ fontSize: '0.78rem' }}>
                          {task.due_date ? (
                            <span className={task.is_overdue ? 'text-danger fw-semibold' : ''}>
                              <i className="bi bi-calendar-event me-1"></i>
                              Due: {formatDate(task.due_date)}
                              {task.due_time ? ` at ${task.due_time}` : ''}
                            </span>
                          ) : (
                            <span>
                              <i className="bi bi-calendar me-1"></i> No due date
                            </span>
                          )}
                          {task.completed_at && (
                            <span className="text-success">
                              <i className="bi bi-check2 me-1"></i> Completed {formatDateTime(task.completed_at)}
                            </span>
                          )}
                        </div>
                      </div>
                    </div>

                    <div className="d-flex align-items-center gap-2 flex-shrink-0">
                      <select
                        className="form-select form-select-sm"
                        style={{ width: '132px' }}
                        value={task.status}
                        onChange={(e) => handleStatusChange(task, e.target.value as 'todo' | 'in_progress' | 'done')}
                        aria-label={`Status for ${task.title}`}
                      >
                        <option value="todo">To Do</option>
                        <option value="in_progress">In Progress</option>
                        <option value="done">Completed</option>
                      </select>

                      <button
                        type="button"
                        className="btn btn-outline-secondary btn-sm"
                        onClick={() => openEditModal(task)}
                        title="Edit task"
                        aria-label={`Edit ${task.title}`}
                      >
                        <i className="bi bi-pencil"></i>
                      </button>

                      <button
                        type="button"
                        className="btn btn-outline-danger btn-sm"
                        onClick={() => setDeletingTask(task)}
                        title="Delete task"
                        aria-label={`Delete ${task.title}`}
                      >
                        <i className="bi bi-trash"></i>
                      </button>
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </div>
      </div>

      {/* Create / Edit Modal */}
      {showTaskModal && (
        <div className="modal d-block" style={{ backgroundColor: 'rgba(15, 23, 42, 0.55)' }} role="dialog" aria-modal="true">
          <div className="modal-dialog modal-dialog-centered">
            <form onSubmit={submitTaskModal} className="modal-content border-0 shadow-lg">
              <div className="modal-header">
                <h5 className="modal-title fw-bold">
                  {editingTask ? 'Edit Personal Task' : 'Create Personal Task'}
                </h5>
                <button
                  type="button"
                  className="btn-close"
                  onClick={() => setShowTaskModal(false)}
                  aria-label="Close"
                />
              </div>
              <div className="modal-body d-flex flex-column gap-3">
                <div>
                  <label className="form-label small fw-semibold">Task Title *</label>
                  <input
                    type="text"
                    className={`form-control ${taskForm.errors.title ? 'is-invalid' : ''}`}
                    value={taskForm.data.title}
                    onChange={(e) => taskForm.setData('title', e.target.value)}
                    placeholder="e.g., Follow up on Ward-2 discharge audit"
                    required
                    maxLength={200}
                  />
                  {taskForm.errors.title && <div className="invalid-feedback">{taskForm.errors.title}</div>}
                </div>

                <div>
                  <label className="form-label small fw-semibold">Notes / Description</label>
                  <textarea
                    className={`form-control ${taskForm.errors.description ? 'is-invalid' : ''}`}
                    rows={3}
                    value={taskForm.data.description}
                    onChange={(e) => taskForm.setData('description', e.target.value)}
                    placeholder="Optional details or checklist notes..."
                    maxLength={2000}
                  />
                  {taskForm.errors.description && <div className="invalid-feedback">{taskForm.errors.description}</div>}
                </div>

                <div className="row g-2">
                  <div className="col-sm-4">
                    <label className="form-label small fw-semibold">Category</label>
                    <input
                      type="text"
                      list="task-categories-list"
                      className="form-control"
                      value={taskForm.data.category}
                      onChange={(e) => taskForm.setData('category', e.target.value)}
                      maxLength={60}
                    />
                    <datalist id="task-categories-list">
                      {categories.map((c) => (
                        <option key={c} value={c} />
                      ))}
                    </datalist>
                  </div>
                  <div className="col-sm-4">
                    <label className="form-label small fw-semibold">Priority</label>
                    <select
                      className="form-select"
                      value={taskForm.data.priority}
                      onChange={(e) => taskForm.setData('priority', e.target.value as 'low' | 'medium' | 'high' | 'urgent')}
                    >
                      <option value="low">Low</option>
                      <option value="medium">Medium</option>
                      <option value="high">High</option>
                      <option value="urgent">Urgent</option>
                    </select>
                  </div>
                  <div className="col-sm-4">
                    <label className="form-label small fw-semibold">Status</label>
                    <select
                      className="form-select"
                      value={taskForm.data.status}
                      onChange={(e) => taskForm.setData('status', e.target.value as 'todo' | 'in_progress' | 'done')}
                    >
                      <option value="todo">To Do</option>
                      <option value="in_progress">In Progress</option>
                      <option value="done">Completed</option>
                    </select>
                  </div>
                </div>

                <div className="row g-2">
                  <div className="col-sm-6">
                    <label className="form-label small fw-semibold">Due Date</label>
                    <input
                      type="date"
                      className="form-control"
                      value={taskForm.data.due_date}
                      onChange={(e) => taskForm.setData('due_date', e.target.value)}
                    />
                  </div>
                  <div className="col-sm-6">
                    <label className="form-label small fw-semibold">Due Time</label>
                    <input
                      type="time"
                      className="form-control"
                      value={taskForm.data.due_time}
                      onChange={(e) => taskForm.setData('due_time', e.target.value)}
                    />
                  </div>
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-outline-secondary btn-sm" onClick={() => setShowTaskModal(false)}>
                  Cancel
                </button>
                <button type="submit" className="btn btn-dark btn-sm px-3 fw-semibold" disabled={taskForm.processing}>
                  {taskForm.processing ? 'Saving...' : editingTask ? 'Save Changes' : 'Create Task'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Delete Confirmation Modal */}
      {deletingTask && (
        <div className="modal d-block" style={{ backgroundColor: 'rgba(15, 23, 42, 0.55)' }} role="dialog" aria-modal="true">
          <div className="modal-dialog modal-dialog-centered modal-sm">
            <div className="modal-content border-0 shadow-lg">
              <div className="modal-header">
                <h6 className="modal-title fw-bold text-danger">Delete Task?</h6>
                <button type="button" className="btn-close" onClick={() => setDeletingTask(null)} aria-label="Close" />
              </div>
              <div className="modal-body small text-muted">
                Remove <strong className="text-dark">{deletingTask.title}</strong> permanently from your personal tasks?
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-outline-secondary btn-sm" onClick={() => setDeletingTask(null)}>
                  Cancel
                </button>
                <button type="button" className="btn btn-danger btn-sm" onClick={confirmDeleteTask}>
                  Delete
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </AppLayout>
  );
}
