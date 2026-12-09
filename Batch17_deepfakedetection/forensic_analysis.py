"""
Forensic Analysis Module for Deepfake/AI Image Detection
Implements: Frequency Analysis (FFT), Error Level Analysis (ELA), and Noise Pattern Analysis

These features demonstrate pixel, frequency, and forensic analysis capabilities
as required for comprehensive AI-generated image detection.
"""

import cv2
import numpy as np
from PIL import Image, ImageChops, ImageEnhance
import os


def compute_fft_spectrum(image_path, output_path):
    """
    Compute FFT (Fast Fourier Transform) Power Spectrum
    
    AI-generated images often show unnatural frequency patterns:
    - Real images: Natural, organic frequency distribution
    - AI images: Often have repeating patterns or uniform frequency signatures
    
    Args:
        image_path: Path to input image
        output_path: Path to save FFT spectrum visualization
    
    Returns:
        dict with analysis metrics
    """
    # Read image in grayscale
    img = cv2.imread(image_path, cv2.IMREAD_GRAYSCALE)
    if img is None:
        return None
    
    # Resize for consistent analysis
    img = cv2.resize(img, (512, 512))
    
    # Apply FFT
    f_transform = np.fft.fft2(img)
    f_shift = np.fft.fftshift(f_transform)
    
    # Compute magnitude spectrum (power spectrum)
    magnitude_spectrum = 20 * np.log(np.abs(f_shift) + 1)
    
    # Normalize for visualization
    magnitude_spectrum = cv2.normalize(magnitude_spectrum, None, 0, 255, cv2.NORM_MINMAX)
    magnitude_spectrum = magnitude_spectrum.astype(np.uint8)
    
    # Apply colormap for better visualization
    colored_spectrum = cv2.applyColorMap(magnitude_spectrum, cv2.COLORMAP_JET)
    
    # Save the result
    cv2.imwrite(output_path, colored_spectrum)
    
    # Compute metrics for analysis
    center_x, center_y = magnitude_spectrum.shape[0] // 2, magnitude_spectrum.shape[1] // 2
    
    # Analyze different frequency bands
    low_freq_region = magnitude_spectrum[center_x-50:center_x+50, center_y-50:center_y+50]
    high_freq_region = np.concatenate([
        magnitude_spectrum[:100, :].flatten(),
        magnitude_spectrum[-100:, :].flatten(),
        magnitude_spectrum[:, :100].flatten(),
        magnitude_spectrum[:, -100:].flatten()
    ])
    
    metrics = {
        "low_freq_mean": float(np.mean(low_freq_region)),
        "high_freq_mean": float(np.mean(high_freq_region)),
        "freq_ratio": float(np.mean(low_freq_region) / (np.mean(high_freq_region) + 1)),
        "spectrum_std": float(np.std(magnitude_spectrum))
    }
    
    return metrics


def compute_ela(image_path, output_path, quality=90):
    """
    Error Level Analysis (ELA)
    
    ELA detects differences in JPEG compression levels across an image.
    - Real photos: Uniform error levels across the image
    - Manipulated/AI images: Inconsistent error levels in different regions
    
    Args:
        image_path: Path to input image
        output_path: Path to save ELA visualization
        quality: JPEG compression quality for comparison
    
    Returns:
        dict with analysis metrics
    """
    try:
        # Open original image
        original = Image.open(image_path).convert('RGB')
        
        # Create temporary JPEG with specified quality
        # Use proper path handling for any extension
        base_path, ext = os.path.splitext(output_path)
        temp_path = base_path + "_temp.jpg"
        original.save(temp_path, 'JPEG', quality=quality)
        
        # Open the recompressed image
        recompressed = Image.open(temp_path)
        
        # Calculate the difference
        ela_img = ImageChops.difference(original, recompressed)
        
        # Enhance the difference to make it visible
        extrema = ela_img.getextrema()
        max_diff = max([ex[1] for ex in extrema])
        
        if max_diff == 0:
            max_diff = 1
        
        scale = 255.0 / max_diff
        ela_img = ImageEnhance.Brightness(ela_img).enhance(scale * 10)
        
        # Convert to numpy for further processing
        ela_array = np.array(ela_img)
        
        # Apply colormap for better visualization
        ela_gray = cv2.cvtColor(ela_array, cv2.COLOR_RGB2GRAY)
        ela_colored = cv2.applyColorMap(ela_gray, cv2.COLORMAP_HOT)
        
        # Save the result
        cv2.imwrite(output_path, ela_colored)
        
        # Clean up temp file
        if os.path.exists(temp_path):
            os.remove(temp_path)
        
        # Compute metrics
        metrics = {
            "ela_mean": float(np.mean(ela_gray)),
            "ela_std": float(np.std(ela_gray)),
            "ela_max": float(np.max(ela_gray)),
            "uniformity_score": float(1 - (np.std(ela_gray) / 128))  # Higher = more uniform
        }
        
        return metrics
        
    except Exception as e:
        print(f"ELA Error: {e}")
        return None


def compute_noise_analysis(image_path, output_path):
    """
    Noise Pattern Analysis
    
    Analyzes the noise characteristics of an image:
    - Real photos: Natural, camera-sensor noise patterns
    - AI images: Often have uniform/artificial noise or lack natural noise patterns
    
    Args:
        image_path: Path to input image
        output_path: Path to save noise analysis visualization
    
    Returns:
        dict with analysis metrics
    """
    # Read image
    img = cv2.imread(image_path)
    if img is None:
        return None
    
    # Resize for consistent analysis
    img = cv2.resize(img, (512, 512))
    
    # Convert to grayscale
    gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
    
    # Apply Gaussian blur to get the "clean" version
    blurred = cv2.GaussianBlur(gray, (5, 5), 0)
    
    # Extract noise by subtracting blurred from original
    noise = cv2.absdiff(gray, blurred)
    
    # Enhance noise visibility
    noise_enhanced = cv2.normalize(noise, None, 0, 255, cv2.NORM_MINMAX)
    
    # Apply morphological operations to highlight noise patterns
    kernel = np.ones((3, 3), np.uint8)
    noise_morphed = cv2.morphologyEx(noise_enhanced, cv2.MORPH_GRADIENT, kernel)
    
    # Apply colormap for visualization
    noise_colored = cv2.applyColorMap(noise_enhanced, cv2.COLORMAP_VIRIDIS)
    
    # Save the result
    cv2.imwrite(output_path, noise_colored)
    
    # Compute metrics
    # Split image into blocks and analyze noise consistency
    block_size = 64
    noise_values = []
    for i in range(0, 512, block_size):
        for j in range(0, 512, block_size):
            block = noise[i:i+block_size, j:j+block_size]
            noise_values.append(np.mean(block))
    
    metrics = {
        "noise_mean": float(np.mean(noise)),
        "noise_std": float(np.std(noise)),
        "noise_consistency": float(np.std(noise_values)),  # Lower = more consistent noise
        "noise_energy": float(np.sum(noise ** 2) / noise.size)
    }
    
    return metrics


def perform_full_forensic_analysis(image_path, filename, static_folder="static"):
    """
    Perform complete forensic analysis on an image
    
    Args:
        image_path: Full path to input image
        filename: Filename for saving outputs
        static_folder: Path to static folder
    
    Returns:
        dict containing all analysis results and output paths
    """
    results = {
        "fft": None,
        "ela": None,
        "noise": None,
        "overall_score": 0
    }
    
    # FFT Analysis
    fft_output = os.path.join(static_folder, "FFT", filename)
    fft_metrics = compute_fft_spectrum(image_path, fft_output)
    if fft_metrics:
        results["fft"] = fft_metrics
    
    # ELA Analysis
    ela_output = os.path.join(static_folder, "ELA", filename)
    ela_metrics = compute_ela(image_path, ela_output)
    if ela_metrics:
        results["ela"] = ela_metrics
    
    # Noise Analysis
    noise_output = os.path.join(static_folder, "NoiseAnalysis", filename)
    noise_metrics = compute_noise_analysis(image_path, noise_output)
    if noise_metrics:
        results["noise"] = noise_metrics
    
    # Calculate overall forensic score (0-100)
    # This is a simplified heuristic - higher values suggest potential manipulation
    if all([results["fft"], results["ela"], results["noise"]]):
        # Factors that might indicate AI generation:
        # - High frequency ratio in FFT
        # - Non-uniform ELA
        # - Consistent/artificial noise patterns
        
        fft_score = min(results["fft"]["freq_ratio"] * 10, 100)
        ela_score = (1 - results["ela"]["uniformity_score"]) * 100
        noise_score = (1 - min(results["noise"]["noise_consistency"] / 50, 1)) * 100
        
        results["overall_score"] = round((fft_score + ela_score + noise_score) / 3, 2)
    
    return results


if __name__ == "__main__":
    # Test the module
    import sys
    if len(sys.argv) > 1:
        test_image = sys.argv[1]
        results = perform_full_forensic_analysis(test_image, "test.jpg")
        print("Forensic Analysis Results:")
        print(f"FFT Metrics: {results['fft']}")
        print(f"ELA Metrics: {results['ela']}")
        print(f"Noise Metrics: {results['noise']}")
        print(f"Overall Score: {results['overall_score']}")
