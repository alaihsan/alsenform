/** Letters and digits that cannot be mistaken for one another when read out or typed. */
const PASSWORD_CHARACTERS = 'abcdefghjkmnpqrstuvwxyz23456789';

/** The shortest password of an account, as the server requires it. */
export const MIN_STUDENT_PASSWORD = 6;
export const MIN_STAFF_PASSWORD = 8;

const pick = (characters: string, length: number): string => {
    // Values past the last full round of the characters are drawn again, so each is as likely.
    const limit = 256 - (256 % characters.length);
    let password = '';
    while (password.length < length) {
        for (const value of crypto.getRandomValues(new Uint8Array(length * 2))) {
            if (value < limit && password.length < length) {
                password += characters[value % characters.length];
            }
        }
    }
    return password;
};

/** Six digits: easy to pass on to a student. */
export const randomStudentPassword = (): string => pick('0123456789', MIN_STUDENT_PASSWORD);

/** For teachers and admins, whose account opens every exam. */
export const randomStaffPassword = (): string => pick(PASSWORD_CHARACTERS, 12);
