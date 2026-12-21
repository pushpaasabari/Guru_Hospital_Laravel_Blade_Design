import React from 'react';

interface Props {
  text: string;
  className?: string;
}

const TOKEN_REGEX =
  /(\*_[^*\n]+_\*|_\*[^_\n]+\*_|https?:\/\/[^\s<>"]+|\*[^*\n]+\*|_[^_\n]+_|~[^~\n]+~)/g;

/**
 * Safely renders WhatsApp markdown formatting (*bold*, _italic_, *_bold italic_*, ~strike~,
 * and http/https links) as React nodes without dangerouslySetInnerHTML.
 */
export default function WhatsappFormattedText({ text, className = '' }: Props) {
  const lines = String(text || '').split('\n');

  return (
    <span className={className} style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>
      {lines.map((line, lineIdx) => {
        const nodes: React.ReactNode[] = [];
        let lastIndex = 0;
        let tokenIdx = 0;

        TOKEN_REGEX.lastIndex = 0;
        let match: RegExpExecArray | null;
        while ((match = TOKEN_REGEX.exec(line)) !== null) {
          if (match.index > lastIndex) {
            nodes.push(line.slice(lastIndex, match.index));
          }

          const token = match[0];
          const key = `t-${lineIdx}-${tokenIdx++}`;

          if ((token.startsWith('*_') && token.endsWith('_*')) || (token.startsWith('_*') && token.endsWith('*_'))) {
            nodes.push(
              <strong key={key}>
                <em>{token.slice(2, -2)}</em>
              </strong>
            );
          } else if (/^https?:\/\//i.test(token)) {
            nodes.push(
              <a
                key={key}
                href={token}
                target="_blank"
                rel="noreferrer"
                className="text-primary text-decoration-underline"
              >
                {token}
              </a>
            );
          } else if (token.startsWith('*') && token.endsWith('*')) {
            nodes.push(<strong key={key}>{token.slice(1, -1)}</strong>);
          } else if (token.startsWith('_') && token.endsWith('_')) {
            nodes.push(<em key={key}>{token.slice(1, -1)}</em>);
          } else if (token.startsWith('~') && token.endsWith('~')) {
            nodes.push(<s key={key}>{token.slice(1, -1)}</s>);
          } else {
            nodes.push(token);
          }

          lastIndex = match.index + token.length;
        }

        if (lastIndex < line.length) {
          nodes.push(line.slice(lastIndex));
        }

        return (
          <React.Fragment key={`l-${lineIdx}`}>
            {nodes}
            {lineIdx < lines.length - 1 ? '\n' : null}
          </React.Fragment>
        );
      })}
    </span>
  );
}
