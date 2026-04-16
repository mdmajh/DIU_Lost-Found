// frontend/js/otp.js

class OTPManager {
    constructor() {
        this.attempts = 0;
        this.maxAttempts = 5;
    }
    
    async verifyOTP(claimId, otpCode) {
        if (this.attempts >= this.maxAttempts) {
            Toast.error('Maximum attempts exceeded. Please contact support.');
            return false;
        }
        
        try {
            const formData = new FormData();
            formData.append('action', 'verify');
            formData.append('claim_id', claimId);
            formData.append('otp_code', otpCode);
            
            const response = await fetch('../backend/api/otp.php', {
                method: 'POST',
                body: formData
            });
            
            const data = await response.json();
            console.log('OTP Verification response:', data);
            
            if (data.success) {
                Toast.success(data.message || 'OTP verified successfully!');
                this.attempts = 0;
                return true;
            } else {
                this.attempts++;
                Toast.error(data.message || 'Invalid OTP');
                return false;
            }
        } catch (error) {
            console.error('OTP verification error:', error);
            Toast.error('Verification failed. Please try again.');
            return false;
        }
    }
    
    generateOTPInputs(container) {
        container.innerHTML = '';
        const otpContainer = document.createElement('div');
        otpContainer.className = 'otp-input-container';
        otpContainer.style.cssText = 'display: flex; gap: 0.5rem; justify-content: center;';
        
        for (let i = 0; i < 6; i++) {
            const input = document.createElement('input');
            input.type = 'text';
            input.maxLength = 1;
            input.className = 'otp-digit';
            input.dataset.index = i;
            input.style.cssText = 'width: 50px; height: 60px; text-align: center; font-size: 1.5rem; font-weight: 600; border: 2px solid #E1E8ED; border-radius: 8px;';
            
            input.addEventListener('input', (e) => {
                if (e.target.value) {
                    const next = container.querySelector(`[data-index="${i + 1}"]`);
                    if (next) next.focus();
                }
            });
            
            input.addEventListener('keydown', (e) => {
                if (e.key === 'Backspace' && !e.target.value) {
                    const prev = container.querySelector(`[data-index="${i - 1}"]`);
                    if (prev) prev.focus();
                }
            });
            
            input.addEventListener('paste', (e) => {
                e.preventDefault();
                const pasted = e.clipboardData.getData('text');
                const digits = pasted.replace(/\D/g, '').slice(0, 6);
                
                digits.split('').forEach((digit, index) => {
                    const input = container.querySelector(`[data-index="${index}"]`);
                    if (input) {
                        input.value = digit;
                        if (index === 5) input.focus();
                    }
                });
            });
            
            otpContainer.appendChild(input);
        }
        
        container.appendChild(otpContainer);
    }
    
    getOTPValue(container) {
        const inputs = container.querySelectorAll('.otp-digit');
        return Array.from(inputs).map(input => input.value).join('');
    }
    
    startTimer(expiresAt, displayElement) {
        const updateTimer = () => {
            const now = new Date();
            const expires = new Date(expiresAt);
            const diff = expires - now;
            
            if (diff <= 0) {
                displayElement.textContent = 'OTP Expired';
                displayElement.style.color = '#D32F2F';
                return false;
            }
            
            const hours = Math.floor(diff / (1000 * 60 * 60));
            const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((diff % (1000 * 60)) / 1000);
            
            displayElement.textContent = `${hours}h ${minutes}m ${seconds}s`;
            return true;
        };
        
        updateTimer();
        const interval = setInterval(() => {
            if (!updateTimer()) {
                clearInterval(interval);
            }
        }, 1000);
        
        return interval;
    }
}

const otpManager = new OTPManager();

function setupOTPVerification(claimId, expiresAt) {
    const container = document.getElementById('otp-input-container');
    const timerDisplay = document.getElementById('otp-timer');
    const verifyBtn = document.getElementById('verify-otp-btn');
    
    if (container) {
        otpManager.generateOTPInputs(container);
        otpManager.startTimer(expiresAt, timerDisplay);
        
        // Remove existing listeners
        const newVerifyBtn = verifyBtn.cloneNode(true);
        verifyBtn.parentNode.replaceChild(newVerifyBtn, verifyBtn);
        
        newVerifyBtn.addEventListener('click', async () => {
            const otp = otpManager.getOTPValue(container);
            
            if (otp.length !== 6) {
                Toast.warning('Please enter all 6 digits');
                return;
            }
            
            newVerifyBtn.disabled = true;
            newVerifyBtn.textContent = 'Verifying...';
            
            const success = await otpManager.verifyOTP(claimId, otp);
            
            if (success) {
                setTimeout(() => {
                    window.location.reload();
                }, 1500);
            } else {
                newVerifyBtn.disabled = false;
                newVerifyBtn.textContent = 'Verify OTP';
                
                // Clear inputs on failure
                container.querySelectorAll('.otp-digit').forEach(input => input.value = '');
                container.querySelector('[data-index="0"]').focus();
            }
        });
    }
}