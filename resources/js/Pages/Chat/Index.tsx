import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { formatDateTime } from '../../utils/dateFormatter';
import { isSafeUrl } from '../../utils/inputNormalizers';

interface ChatAttachmentItem {
  id: number;
  original_name: string;
  mime_type?: string | null;
  size_bytes: number;
  size_formatted: string;
  is_image: boolean;
  is_pdf: boolean;
  download_url: string;
  inline_url: string;
}

interface ChatMessageItem {
  id: number;
  conversation_id: number;
  sender_id: number;
  sender_name: string;
  sender_role?: string;
  body?: string | null;
  created_at?: string | null;
  attachments: ChatAttachmentItem[];
}

interface ChatConversationItem {
  id: number;
  type: 'direct' | 'group';
  title: string;
  subtitle: string;
  participant_count: number;
  participants: Array<{
    id?: number | null;
    name: string;
    role: string;
    department?: string | null;
  }>;
  unread_count: number;
  last_message_preview: string;
  last_message_sender?: string | null;
  last_message_at?: string | null;
}

interface DirectoryUser {
  id: number;
  name: string;
  email: string;
  role: string;
  department: string;
}

interface Props {
  conversations: ChatConversationItem[];
  activeConversationId?: number | null;
  initialHasExplicitSelection: boolean;
  messages: ChatMessageItem[];
  directoryUsers: DirectoryUser[];
  limits: {
    maxFileMb: number;
    maxFilesPerMessage: number;
    allowedExtensions: string[];
  };
}

function readCsrfHeaders(): Record<string, string> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (typeof document === 'undefined') return headers;

  const xsrfMatch = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
  if (xsrfMatch?.[1]) {
    try {
      headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrfMatch[1]);
      return headers;
    } catch {
      headers['X-XSRF-TOKEN'] = xsrfMatch[1];
      return headers;
    }
  }

  const metaToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
  if (metaToken) {
    headers['X-CSRF-TOKEN'] = metaToken;
  }
  return headers;
}

function formatClientBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1048576) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / 1048576).toFixed(1)} MB`;
}

function initialsOf(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return 'S';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return `${parts[0][0] || ''}${parts[parts.length - 1][0] || ''}`.toUpperCase();
}

export default function Index({
  conversations,
  activeConversationId,
  initialHasExplicitSelection,
  messages: initialMessages,
  directoryUsers,
  limits,
}: Props) {
  const page = usePage<{ auth: { user: { id: number; name: string } | null } }>();
  const currentUserId = page.props.auth.user?.id ?? 0;

  const [conversationList, setConversationList] = useState<ChatConversationItem[]>(conversations);
  const [threadMessages, setThreadMessages] = useState<ChatMessageItem[]>(initialMessages);
  const [conversationSearch, setConversationSearch] = useState('');
  const [mobileShowThread, setMobileShowThread] = useState<boolean>(initialHasExplicitSelection);

  const [messageBody, setMessageBody] = useState('');
  const [selectedFiles, setSelectedFiles] = useState<File[]>([]);
  const [sendError, setSendError] = useState<string | null>(null);
  const [isSending, setIsSending] = useState(false);

  const [showDirectModal, setShowDirectModal] = useState(false);
  const [directSearch, setDirectSearch] = useState('');

  const [showGroupModal, setShowGroupModal] = useState(false);
  const [groupSearch, setGroupSearch] = useState('');
  const [previewAttachment, setPreviewAttachment] = useState<ChatAttachmentItem | null>(null);

  const fileInputRef = useRef<HTMLInputElement | null>(null);
  const messagesEndRef = useRef<HTMLDivElement | null>(null);

  const groupForm = useForm<{ title: string; participant_ids: number[] }>({
    title: '',
    participant_ids: [],
  });

  useEffect(() => {
    setConversationList(conversations);
  }, [conversations]);

  useEffect(() => {
    setThreadMessages(initialMessages);
  }, [initialMessages, activeConversationId]);

  useEffect(() => {
    if (initialHasExplicitSelection) {
      setMobileShowThread(true);
    }
  }, [initialHasExplicitSelection, activeConversationId]);

  const activeConversation = useMemo(
    () => conversationList.find((c) => c.id === activeConversationId) ?? null,
    [conversationList, activeConversationId]
  );

  // Scroll to bottom when switching conversation or receiving messages
  useEffect(() => {
    if (messagesEndRef.current) {
      messagesEndRef.current.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }
  }, [activeConversationId, threadMessages.length]);

  // Poll incremental messages every 4 seconds for the open conversation
  useEffect(() => {
    if (!activeConversationId) return;

    const timer = window.setInterval(async () => {
      try {
        const lastId = threadMessages.length > 0 ? threadMessages[threadMessages.length - 1].id : 0;
        const res = await fetch(`/chat/${activeConversationId}/messages?after_id=${lastId}`, {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin',
        });
        if (!res.ok) return;
        const payload = await res.json();
        const incoming: ChatMessageItem[] = Array.isArray(payload.messages) ? payload.messages : [];

        if (incoming.length > 0) {
          setThreadMessages((prev) => {
            const seen = new Set(prev.map((m) => m.id));
            const appended = incoming.filter((m) => !seen.has(m.id));
            if (appended.length === 0) return prev;
            const lastMsg = appended[appended.length - 1];
            setConversationList((list) =>
              list.map((c) =>
                c.id === activeConversationId
                  ? {
                      ...c,
                      unread_count: 0,
                      last_message_preview:
                        lastMsg.body?.trim() ||
                        (lastMsg.attachments.length > 0 ? `Attachment: ${lastMsg.attachments[0].original_name}` : c.last_message_preview),
                      last_message_at: lastMsg.created_at ?? c.last_message_at,
                    }
                  : c
              )
            );
            return [...prev, ...appended];
          });
        }

        if (typeof payload.unread_total === 'number') {
          window.dispatchEvent(new CustomEvent('guru-chat-unread-updated', { detail: payload.unread_total }));
        }
      } catch {
        // Ignore transient poll errors silently
      }
    }, 4000);

    return () => window.clearInterval(timer);
  }, [activeConversationId, threadMessages]);

  const filteredConversations = useMemo(() => {
    const q = conversationSearch.trim().toLowerCase();
    if (!q) return conversationList;
    return conversationList.filter(
      (c) =>
        c.title.toLowerCase().includes(q) ||
        c.subtitle.toLowerCase().includes(q) ||
        c.last_message_preview.toLowerCase().includes(q)
    );
  }, [conversationList, conversationSearch]);

  const filteredDirectUsers = useMemo(() => {
    const q = directSearch.trim().toLowerCase();
    if (!q) return directoryUsers;
    return directoryUsers.filter(
      (u) =>
        u.name.toLowerCase().includes(q) ||
        u.role.toLowerCase().includes(q) ||
        u.department.toLowerCase().includes(q)
    );
  }, [directoryUsers, directSearch]);

  const filteredGroupUsers = useMemo(() => {
    const q = groupSearch.trim().toLowerCase();
    if (!q) return directoryUsers;
    return directoryUsers.filter(
      (u) =>
        u.name.toLowerCase().includes(q) ||
        u.role.toLowerCase().includes(q) ||
        u.department.toLowerCase().includes(q)
    );
  }, [directoryUsers, groupSearch]);

  const handleSelectConversation = (convId: number) => {
    setMobileShowThread(true);
    setSendError(null);
    if (convId === activeConversationId) return;
    router.get('/chat', { conversation: convId }, { preserveScroll: true });
  };

  const handleStartDirect = (recipientId: number) => {
    setShowDirectModal(false);
    setDirectSearch('');
    router.post('/chat/direct', { recipient_id: recipientId }, {
      onSuccess: () => setMobileShowThread(true),
    });
  };

  const toggleGroupParticipant = (userId: number) => {
    const current = groupForm.data.participant_ids;
    if (current.includes(userId)) {
      groupForm.setData('participant_ids', current.filter((id) => id !== userId));
    } else {
      groupForm.setData('participant_ids', [...current, userId]);
    }
  };

  const handleCreateGroup = (e: React.FormEvent) => {
    e.preventDefault();
    groupForm.post('/chat/group', {
      onSuccess: () => {
        setShowGroupModal(false);
        groupForm.reset();
        setMobileShowThread(true);
      },
    });
  };

  const handleFilesSelected = (e: React.ChangeEvent<HTMLInputElement>) => {
    const picked = Array.from(e.target.files || []);
    e.target.value = '';
    if (picked.length === 0) return;

    setSendError(null);
    const maxBytes = limits.maxFileMb * 1024 * 1024;
    const merged = [...selectedFiles];

    for (const file of picked) {
      if (merged.length >= limits.maxFilesPerMessage) {
        setSendError(`You can attach up to ${limits.maxFilesPerMessage} files per message.`);
        break;
      }
      if (file.size > maxBytes) {
        setSendError(`"${file.name}" exceeds the ${limits.maxFileMb} MB size limit.`);
        continue;
      }
      const ext = (file.name.split('.').pop() || '').toLowerCase();
      if (!limits.allowedExtensions.includes(ext)) {
        setSendError(`File type .${ext || 'unknown'} is not permitted.`);
        continue;
      }
      merged.push(file);
    }

    setSelectedFiles(merged);
  };

  const handleRemoveFile = (index: number) => {
    setSelectedFiles((prev) => prev.filter((_, idx) => idx !== index));
  };

  const handleSendMessage = async (e?: React.FormEvent) => {
    if (e) e.preventDefault();
    if (!activeConversationId || isSending) return;
    if (!messageBody.trim() && selectedFiles.length === 0) return;

    setIsSending(true);
    setSendError(null);

    try {
      const formData = new FormData();
      if (messageBody.trim()) {
        formData.append('body', messageBody.trim());
      }
      selectedFiles.forEach((file) => {
        formData.append('attachments[]', file);
      });

      const res = await fetch(`/chat/${activeConversationId}/messages`, {
        method: 'POST',
        headers: readCsrfHeaders(),
        body: formData,
        credentials: 'same-origin',
      });

      const payload = await res.json().catch(() => null);
      if (!res.ok) {
        const firstFieldError =
          payload?.errors && typeof payload.errors === 'object'
            ? Object.values(payload.errors).flat()[0]
            : null;
        setSendError(String(firstFieldError || payload?.message || 'Unable to send message.'));
        return;
      }

      if (payload?.message) {
        const sentMsg: ChatMessageItem = payload.message;
        setThreadMessages((prev) => (prev.some((m) => m.id === sentMsg.id) ? prev : [...prev, sentMsg]));
        setConversationList((prev) => {
          const updated = prev.map((c) =>
            c.id === activeConversationId
              ? {
                  ...c,
                  unread_count: 0,
                  last_message_preview:
                    sentMsg.body?.trim() ||
                    (sentMsg.attachments.length > 0 ? `Attachment: ${sentMsg.attachments[0].original_name}` : c.last_message_preview),
                  last_message_at: sentMsg.created_at ?? c.last_message_at,
                }
              : c
          );
          return [...updated].sort((a, b) => {
            const ta = a.last_message_at ? Date.parse(a.last_message_at) : 0;
            const tb = b.last_message_at ? Date.parse(b.last_message_at) : 0;
            return tb - ta;
          });
        });
      }

      if (typeof payload?.unread_total === 'number') {
        window.dispatchEvent(new CustomEvent('guru-chat-unread-updated', { detail: payload.unread_total }));
      }

      setMessageBody('');
      setSelectedFiles([]);
    } catch {
      setSendError('Network error while sending message. Please try again.');
    } finally {
      setIsSending(false);
    }
  };

  return (
    <AppLayout>
      <Head title="Staff Chat & File Sharing" />

      <div className="d-flex flex-column gap-3">
        {/* Page Header */}
        <div className="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
          <div>
            <h1 className="h4 fw-bold text-dark mb-1">Staff Chat & File Sharing</h1>
            <p className="text-muted small mb-0">
              Message staff and share private documents or images.
            </p>
          </div>
          <div className="d-flex flex-wrap gap-2 flex-shrink-0">
            <button
              type="button"
              className="btn btn-dark btn-sm px-3 fw-semibold text-nowrap"
              onClick={() => setShowDirectModal(true)}
            >
              <i className="bi bi-chat-dots me-1"></i> New Direct Chat
            </button>
            <button
              type="button"
              className="btn btn-outline-dark btn-sm px-3 fw-semibold text-nowrap"
              onClick={() => setShowGroupModal(true)}
            >
              <i className="bi bi-people me-1"></i> New Group
            </button>
          </div>
        </div>

        {/* Split Chat Shell */}
        <div className="fg-chat-shell shadow-sm">
          {/* Left Conversation Sidebar */}
          <aside className={`fg-chat-sidebar ${mobileShowThread && activeConversation ? 'd-none d-md-flex' : 'd-flex'}`}>
            <div className="p-3 border-bottom bg-white">
              <div className="input-group input-group-sm">
                <span className="input-group-text bg-light border-end-0 text-muted">
                  <i className="bi bi-search"></i>
                </span>
                <input
                  type="search"
                  className="form-control border-start-0"
                  placeholder="Search conversations..."
                  value={conversationSearch}
                  onChange={(e) => setConversationSearch(e.target.value)}
                />
              </div>
            </div>

            <div className="flex-grow-1 overflow-auto">
              {filteredConversations.length === 0 ? (
                <div className="p-4 text-center text-muted small">
                  <i className="bi bi-chat-square-text fs-3 d-block mb-2 opacity-50"></i>
                  <div className="fw-semibold text-dark mb-1">No conversations yet</div>
                  <p className="mb-3">Start a direct chat or create a group to message hospital colleagues.</p>
                  <button
                    type="button"
                    className="btn btn-dark btn-sm"
                    onClick={() => setShowDirectModal(true)}
                  >
                    + Start Chat
                  </button>
                </div>
              ) : (
                filteredConversations.map((conv) => {
                  const isActive = conv.id === activeConversationId;
                  return (
                    <button
                      key={conv.id}
                      type="button"
                      onClick={() => handleSelectConversation(conv.id)}
                      className={`w-100 text-start border-0 border-bottom px-3 py-2 d-flex align-items-start gap-2 ${
                        isActive ? 'bg-white border-start border-3 border-dark' : 'bg-transparent'
                      }`}
                    >
                      <div
                        className={`rounded-circle d-flex align-items-center justify-content-center flex-shrink-0 fw-bold ${
                          conv.type === 'group' ? 'bg-primary-subtle text-primary' : 'bg-dark text-white'
                        }`}
                        style={{ width: 38, height: 38, fontSize: '0.8rem' }}
                      >
                        {conv.type === 'group' ? <i className="bi bi-people-fill"></i> : initialsOf(conv.title)}
                      </div>

                      <div className="flex-grow-1 min-w-0">
                        <div className="d-flex align-items-center justify-content-between gap-2">
                          <span className="fw-semibold text-dark text-truncate" style={{ fontSize: '0.88rem' }}>
                            {conv.title}
                          </span>
                          {conv.unread_count > 0 && (
                            <span className="badge rounded-pill bg-primary" style={{ fontSize: '0.7rem' }}>
                              {conv.unread_count}
                            </span>
                          )}
                        </div>
                        <div className="text-muted text-truncate" style={{ fontSize: '0.75rem' }}>
                          {conv.last_message_preview}
                        </div>
                      </div>
                    </button>
                  );
                })
              )}
            </div>
          </aside>

          {/* Right Message Thread */}
          <section className={`fg-chat-thread ${!mobileShowThread || !activeConversation ? 'd-none d-md-flex' : 'd-flex'}`}>
            {!activeConversation ? (
              <div className="m-auto text-center p-4 text-muted" style={{ maxWidth: 420 }}>
                <i className="bi bi-chat-left-heart fs-1 d-block mb-3 opacity-50"></i>
                <h5 className="fw-bold text-dark mb-2">Select a conversation</h5>
                <p className="small mb-3">
                  Choose an existing thread from the left panel or start a new conversation with another staff member to exchange messages and clinical files safely.
                </p>
                <div className="d-flex justify-content-center gap-2">
                  <button type="button" className="btn btn-dark btn-sm px-3" onClick={() => setShowDirectModal(true)}>
                    New Direct Chat
                  </button>
                  <button type="button" className="btn btn-outline-dark btn-sm px-3" onClick={() => setShowGroupModal(true)}>
                    Create Group
                  </button>
                </div>
              </div>
            ) : (
              <>
                {/* Conversation Header */}
                <div className="px-3 py-2 border-bottom bg-white d-flex align-items-center justify-content-between gap-2">
                  <div className="d-flex align-items-center gap-2 min-w-0">
                    <button
                      type="button"
                      className="btn btn-outline-secondary btn-sm d-md-none"
                      onClick={() => setMobileShowThread(false)}
                      aria-label="Back to conversations"
                    >
                      <i className="bi bi-arrow-left"></i>
                    </button>

                    <div
                      className={`rounded-circle d-flex align-items-center justify-content-center flex-shrink-0 fw-bold ${
                        activeConversation.type === 'group' ? 'bg-primary-subtle text-primary' : 'bg-dark text-white'
                      }`}
                      style={{ width: 38, height: 38, fontSize: '0.82rem' }}
                    >
                      {activeConversation.type === 'group' ? (
                        <i className="bi bi-people-fill"></i>
                      ) : (
                        initialsOf(activeConversation.title)
                      )}
                    </div>

                    <div className="min-w-0">
                      <div className="fw-bold text-dark text-truncate">{activeConversation.title}</div>
                      <div className="text-muted text-truncate" style={{ fontSize: '0.76rem' }}>
                        {activeConversation.subtitle}
                        {activeConversation.type === 'group' && activeConversation.participants.length > 0 && (
                          <> &middot; {activeConversation.participants.map((p) => p.name).join(', ')}</>
                        )}
                      </div>
                    </div>
                  </div>

                  <span className="badge bg-success-subtle text-success border border-success-subtle d-none d-sm-inline-flex align-items-center gap-1">
                    <span className="rounded-circle bg-success d-inline-block" style={{ width: 6, height: 6 }}></span>
                    Live Sync
                  </span>
                </div>

                {/* Messages Scroll Timeline */}
                <div className="fg-chat-messages d-flex flex-column gap-3">
                  {threadMessages.length === 0 ? (
                    <div className="text-center text-muted my-auto small">
                      No messages in this conversation yet. Say hello or attach a document below.
                    </div>
                  ) : (
                    threadMessages.map((msg) => {
                      const isMine = msg.sender_id === currentUserId;
                      return (
                        <div
                          key={msg.id}
                          className={`d-flex flex-column ${isMine ? 'align-items-end' : 'align-items-start'}`}
                        >
                          <div className="small text-muted mb-1 px-1" style={{ fontSize: '0.72rem' }}>
                            <strong className="text-dark">{isMine ? 'You' : msg.sender_name}</strong>
                            {msg.created_at && <span className="ms-2">{formatDateTime(msg.created_at)}</span>}
                          </div>

                          <div className={`fg-chat-bubble shadow-sm ${isMine ? 'fg-chat-bubble--mine' : 'fg-chat-bubble--theirs'}`}>
                            {msg.body && (
                              <div className="small" style={{ whiteSpace: 'pre-wrap' }}>
                                {msg.body}
                              </div>
                            )}

                            {msg.attachments.length > 0 && (
                              <div className={`d-flex flex-column gap-2 ${msg.body ? 'mt-2 pt-2 border-top border-secondary border-opacity-25' : ''}`}>
                                {msg.attachments.map((att) => (
                                  <div
                                    key={att.id}
                                    className={`rounded-2 p-2 ${isMine ? 'bg-white bg-opacity-10' : 'bg-light border'}`}
                                  >
                                    {att.is_image && (
                                      <button
                                        type="button"
                                        onClick={() => setPreviewAttachment(att)}
                                        className="btn p-0 border-0 d-block mb-2 w-100 text-start"
                                      >
                                        <img
                                          src={isSafeUrl(att.inline_url) ? att.inline_url : undefined}
                                          alt={att.original_name}
                                          className="img-fluid rounded-2 border"
                                          style={{ maxHeight: 210, objectFit: 'cover' }}
                                        />
                                      </button>
                                    )}

                                    <div className="d-flex align-items-center justify-content-between gap-2">
                                      <div className="min-w-0 d-flex align-items-center gap-2">
                                        <i className={`bi ${att.is_image ? 'bi-image' : att.is_pdf ? 'bi-file-earmark-pdf' : 'bi-file-earmark-text'}`}></i>
                                        <div className="min-w-0">
                                          <div className="text-truncate fw-semibold" style={{ fontSize: '0.78rem', maxWidth: 210 }}>
                                            {att.original_name}
                                          </div>
                                          <div style={{ fontSize: '0.7rem', opacity: 0.8 }}>{att.size_formatted}</div>
                                        </div>
                                      </div>

                                      <div className="d-flex align-items-center gap-1 flex-shrink-0">
                                        {(att.is_image || att.is_pdf) && (
                                          <button
                                            type="button"
                                            className={`btn btn-sm py-0 px-2 ${isMine ? 'btn-outline-light' : 'btn-outline-dark'}`}
                                            onClick={() => setPreviewAttachment(att)}
                                            title="Preview"
                                          >
                                            <i className="bi bi-eye"></i>
                                          </button>
                                        )}
                                        {isSafeUrl(att.download_url) && (
                                          <a
                                            href={att.download_url}
                                            className={`btn btn-sm py-0 px-2 ${isMine ? 'btn-light text-dark' : 'btn-dark text-white'}`}
                                            title="Download file"
                                          >
                                            <i className="bi bi-download"></i>
                                          </a>
                                        )}
                                      </div>
                                    </div>
                                  </div>
                                ))}
                              </div>
                            )}
                          </div>
                        </div>
                      );
                    })
                  )}
                  <div ref={messagesEndRef} />
                </div>

                {/* Composer */}
                <form onSubmit={handleSendMessage} className="p-2 p-md-3 border-top bg-white">
                  {sendError && (
                    <div className="alert alert-danger py-2 px-3 small mb-2 d-flex align-items-center justify-content-between">
                      <span>{sendError}</span>
                      <button type="button" className="btn-close btn-sm" onClick={() => setSendError(null)} aria-label="Dismiss" />
                    </div>
                  )}

                  {selectedFiles.length > 0 && (
                    <div className="d-flex flex-wrap gap-2 mb-2">
                      {selectedFiles.map((file, idx) => (
                        <span
                          key={`${file.name}-${idx}`}
                          className="badge bg-light text-dark border d-inline-flex align-items-center gap-2 py-1 px-2"
                        >
                          <i className="bi bi-paperclip"></i>
                          <span className="text-truncate" style={{ maxWidth: 160 }}>{file.name}</span>
                          <span className="text-muted">({formatClientBytes(file.size)})</span>
                          <button
                            type="button"
                            className="btn-close"
                            style={{ fontSize: '0.6rem' }}
                            onClick={() => handleRemoveFile(idx)}
                            aria-label={`Remove ${file.name}`}
                          />
                        </span>
                      ))}
                    </div>
                  )}

                  <div className="d-flex align-items-end gap-2">
                    <input
                      ref={fileInputRef}
                      type="file"
                      className="d-none"
                      multiple
                      accept={limits.allowedExtensions.map((ext) => `.${ext}`).join(',')}
                      onChange={handleFilesSelected}
                    />
                    <button
                      type="button"
                      className="btn btn-outline-secondary btn-sm px-2 py-2 flex-shrink-0"
                      onClick={() => fileInputRef.current?.click()}
                      title={`Attach up to ${limits.maxFilesPerMessage} files (max ${limits.maxFileMb} MB each)`}
                      aria-label="Attach files"
                    >
                      <i className="bi bi-paperclip fs-6"></i>
                    </button>

                    <textarea
                      className="form-control form-control-sm"
                      rows={2}
                      placeholder="Write a message... (Enter to send, Shift+Enter for new line)"
                      value={messageBody}
                      onChange={(e) => setMessageBody(e.target.value)}
                      onKeyDown={(e) => {
                        if (e.key === 'Enter' && !e.shiftKey) {
                          e.preventDefault();
                          handleSendMessage();
                        }
                      }}
                      maxLength={4000}
                    />

                    <button
                      type="submit"
                      className="btn btn-dark btn-sm px-3 py-2 fw-semibold flex-shrink-0"
                      disabled={isSending || (!messageBody.trim() && selectedFiles.length === 0)}
                    >
                      {isSending ? (
                        <span>Sending...</span>
                      ) : (
                        <>
                          <i className="bi bi-send me-1"></i> Send
                        </>
                      )}
                    </button>
                  </div>
                  <div className="text-muted mt-1" style={{ fontSize: '0.72rem' }}>
                    Allowed files: PDF, JPG, PNG, DOC/DOCX, XLS/XLSX, CSV, TXT, ZIP (max {limits.maxFileMb} MB per file).
                  </div>
                </form>
              </>
            )}
          </section>
        </div>
      </div>

      {/* New Direct Chat Modal */}
      {showDirectModal && (
        <div className="modal d-block" style={{ backgroundColor: 'rgba(15, 23, 42, 0.55)' }} role="dialog" aria-modal="true">
          <div className="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div className="modal-content border-0 shadow-lg">
              <div className="modal-header">
                <h5 className="modal-title fw-bold">Start Direct Chat</h5>
                <button type="button" className="btn-close" onClick={() => setShowDirectModal(false)} aria-label="Close" />
              </div>
              <div className="modal-body d-flex flex-column gap-3">
                <input
                  type="search"
                  className="form-control form-control-sm"
                  placeholder="Search staff by name, role, or department..."
                  value={directSearch}
                  onChange={(e) => setDirectSearch(e.target.value)}
                />

                <div className="list-group">
                  {filteredDirectUsers.length === 0 ? (
                    <div className="text-center text-muted small py-4">No active staff users match your search.</div>
                  ) : (
                    filteredDirectUsers.map((u) => (
                      <button
                        key={u.id}
                        type="button"
                        onClick={() => handleStartDirect(u.id)}
                        className="list-group-item list-group-item-action d-flex align-items-center justify-content-between gap-2"
                      >
                        <div className="d-flex align-items-center gap-2 min-w-0">
                          <div
                            className="rounded-circle bg-dark text-white d-flex align-items-center justify-content-center fw-bold flex-shrink-0"
                            style={{ width: 34, height: 34, fontSize: '0.78rem' }}
                          >
                            {initialsOf(u.name)}
                          </div>
                          <div className="min-w-0">
                            <div className="fw-semibold text-dark text-truncate">{u.name}</div>
                            <div className="text-muted text-truncate" style={{ fontSize: '0.75rem' }}>
                              {u.role} &middot; {u.department}
                            </div>
                          </div>
                        </div>
                        <span className="btn btn-outline-dark btn-sm flex-shrink-0">Message</span>
                      </button>
                    ))
                  )}
                </div>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* New Group Chat Modal */}
      {showGroupModal && (
        <div className="modal d-block" style={{ backgroundColor: 'rgba(15, 23, 42, 0.55)' }} role="dialog" aria-modal="true">
          <div className="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <form onSubmit={handleCreateGroup} className="modal-content border-0 shadow-lg">
              <div className="modal-header">
                <h5 className="modal-title fw-bold">Create Staff Group Chat</h5>
                <button type="button" className="btn-close" onClick={() => setShowGroupModal(false)} aria-label="Close" />
              </div>
              <div className="modal-body d-flex flex-column gap-3">
                <div>
                  <label className="form-label small fw-semibold">Group Name *</label>
                  <input
                    type="text"
                    className={`form-control ${groupForm.errors.title ? 'is-invalid' : ''}`}
                    placeholder="e.g., OT & Anaesthesia Coordination"
                    value={groupForm.data.title}
                    onChange={(e) => groupForm.setData('title', e.target.value)}
                    required
                    maxLength={150}
                  />
                  {groupForm.errors.title && <div className="invalid-feedback">{groupForm.errors.title}</div>}
                </div>

                <div>
                  <label className="form-label small fw-semibold">
                    Select Members ({groupForm.data.participant_ids.length} selected)
                  </label>
                  <input
                    type="search"
                    className="form-control form-control-sm mb-2"
                    placeholder="Filter staff..."
                    value={groupSearch}
                    onChange={(e) => setGroupSearch(e.target.value)}
                  />
                  {groupForm.errors.participant_ids && (
                    <div className="text-danger small mb-2">{groupForm.errors.participant_ids}</div>
                  )}

                  <div className="border rounded-2 overflow-auto" style={{ maxHeight: 240 }}>
                    {filteredGroupUsers.map((u) => {
                      const checked = groupForm.data.participant_ids.includes(u.id);
                      return (
                        <label
                          key={u.id}
                          className="d-flex align-items-center justify-content-between gap-2 px-3 py-2 border-bottom"
                          style={{ cursor: 'pointer' }}
                        >
                          <div className="d-flex align-items-center gap-2 min-w-0">
                            <input
                              type="checkbox"
                              className="form-check-input mt-0"
                              checked={checked}
                              onChange={() => toggleGroupParticipant(u.id)}
                            />
                            <div className="min-w-0">
                              <div className="fw-semibold small text-dark text-truncate">{u.name}</div>
                              <div className="text-muted text-truncate" style={{ fontSize: '0.72rem' }}>
                                {u.role} &middot; {u.department}
                              </div>
                            </div>
                          </div>
                        </label>
                      );
                    })}
                  </div>
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-outline-secondary btn-sm" onClick={() => setShowGroupModal(false)}>
                  Cancel
                </button>
                <button
                  type="submit"
                  className="btn btn-dark btn-sm px-3 fw-semibold"
                  disabled={groupForm.processing || !groupForm.data.title.trim() || groupForm.data.participant_ids.length === 0}
                >
                  {groupForm.processing ? 'Creating...' : 'Create Group'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Attachment Preview Modal (Images & PDF) */}
      {previewAttachment && (
        <div className="modal d-block" style={{ backgroundColor: 'rgba(15, 23, 42, 0.72)' }} role="dialog" aria-modal="true">
          <div className="modal-dialog modal-xl modal-dialog-centered">
            <div className="modal-content border-0 shadow-lg">
              <div className="modal-header">
                <h6 className="modal-title fw-bold text-truncate">{previewAttachment.original_name}</h6>
                <div className="d-flex align-items-center gap-2">
                  {isSafeUrl(previewAttachment.download_url) && (
                    <a href={previewAttachment.download_url} className="btn btn-dark btn-sm">
                      <i className="bi bi-download me-1"></i> Download ({previewAttachment.size_formatted})
                    </a>
                  )}
                  <button
                    type="button"
                    className="btn-close"
                    onClick={() => setPreviewAttachment(null)}
                    aria-label="Close"
                  />
                </div>
              </div>
              <div className="modal-body text-center bg-light p-3">
                {!isSafeUrl(previewAttachment.inline_url) ? (
                  <div className="text-muted py-4">Attachment preview unavailable.</div>
                ) : previewAttachment.is_image ? (
                  <img
                    src={previewAttachment.inline_url}
                    alt={previewAttachment.original_name}
                    className="img-fluid rounded border shadow-sm"
                    style={{ maxHeight: '72vh' }}
                  />
                ) : (
                  <iframe
                    src={previewAttachment.inline_url}
                    title={previewAttachment.original_name}
                    className="w-100 rounded border bg-white"
                    style={{ height: '72vh' }}
                  />
                )}
              </div>
            </div>
          </div>
        </div>
      )}
    </AppLayout>
  );
}
